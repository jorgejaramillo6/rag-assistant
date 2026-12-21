<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Message;
use App\Services\DocumentAccess;
use App\Services\RagAnswerer;
use App\Services\SearchHit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ChatController extends Controller
{
    /**
     * Muestra la página del chat (React: resources/js/pages/chat/index.tsx).
     * No le pasamos props: la conversación vive en el navegador.
     */
    public function index(): Response
    {
        return Inertia::render('chat/index');
    }

    /**
     * Recibe una pregunta y responde EN STREAMING.
     *
     * Protocolo (NDJSON = un JSON por línea):
     *   {"type":"conversation","id":"..."}   ← la conversación (nueva o la que siguió)
     *   {"type":"understanding",...}         ← qué se entendió (charla o búsqueda, y cómo buscó)
     *   {"type":"scope","document":{...}}    ← si se buscó en UN documento (elegido o nombrado)
     *   {"type":"catalog","documents":[...]} ← si pidió la lista de documentos
     *   {"type":"sources","sources":[...]}   ← las fuentes encontradas
     *   {"type":"token","text":"..."}         ← muchas veces, pedacitos de texto
     *   {"type":"done","seconds":1.4}         ← al final
     *   {"type":"error","message":"..."}      ← solo si algo falla a mitad de camino
     */
    public function ask(Request $request, RagAnswerer $rag, DocumentAccess $access): StreamedResponse
    {
        // La validación ocurre ANTES de abrir el stream:
        // si falla, el navegador recibe un 422 normal.
        $data = $request->validate([
            'question' => ['required', 'string', 'max:1000'],
            'conversation_id' => ['nullable', 'string', 'size:26'],
            'document_id' => ['nullable', 'string', 'size:26'], // "buscar solo en este documento"
        ]);

        $user = $request->user();
        $question = $data['question'];

        // Conversación: se busca SOLO entre las del usuario. Una ajena da 404,
        // así nadie puede leer (ni continuar) el historial de otra persona.
        $conversation = isset($data['conversation_id'])
            ? $user->conversations()->findOrFail($data['conversation_id'])
            : $user->conversations()->create(['title' => Str::limit($question, 117)]);

        // Documento elegido: tiene que ser uno que el usuario puede ver (si no, 404 como la conversación)
        $documentId = $data['document_id'] ?? null;
        abort_if($documentId !== null && ! $access->documents($user)->whereKey($documentId)->exists(), 404);

        // Memoria: los últimos 3 intercambios, leídos ANTES de guardar la pregunta nueva
        $history = $conversation->history(3);
        $conversation->messages()->create(['role' => Message::USER, 'content' => $question]);

        return response()->stream(function () use ($rag, $user, $question, $conversation, $history, $documentId) {
            // Envía una línea JSON y la empuja al navegador de inmediato.
            // Sin flush(), PHP juntaría todo y lo mandaría al final (sin efecto "escribiendo").
            $send = function (array $event): void {
                echo json_encode($event, JSON_UNESCAPED_UNICODE)."\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };

            $start = microtime(true);
            $send(['type' => 'conversation', 'id' => $conversation->id]);

            try {
                // 1) Entender la pregunta (con la conversación previa) + búsqueda
                $plan = $rag->prepare($user, $question, history: $history, documentId: $documentId);
                $understanding = $plan->understanding;

                // Lo que se entendió (el chat muestra cómo completó y con qué palabras buscó)
                $send([
                    'type' => 'understanding',
                    'intent' => $understanding->intent,
                    'question' => $understanding->question,
                    'search_query' => $understanding->searchQuery,
                    // Modo herramientas: qué herramientas eligió el modelo y con qué argumentos
                    'tools' => array_map(fn (array $s) => ['name' => $s['tool'], 'arguments' => $s['arguments']], $plan->trace),
                ]);

                // Documento en el que se buscó (elegido o nombrado): el chat lo deja fijado
                if ($plan->document !== null) {
                    $send(['type' => 'scope', 'document' => ['id' => $plan->document->id, 'title' => $plan->document->title()]]);
                }

                // Catálogo: la lista con ids, para que el chat la dibuje clickeable
                if ($plan->catalog !== null) {
                    $send(['type' => 'catalog', 'documents' => $plan->catalog->map(fn (Document $d) => [
                        'id' => $d->id,
                        'title' => $d->title(),
                        'resource' => $d->collection->name,
                    ])->all()]);
                }

                // 2) Enviamos las fuentes ANTES de la respuesta.
                //    El número n coincide con el [n] que usa el prompt.
                $sources = $plan->hits->values()->map(fn (SearchHit $hit, int $i) => [
                    'n' => $i + 1,
                    'document_id' => $hit->documentId,
                    'document' => $hit->documentName,
                    'page' => $hit->page,
                    'excerpt' => Str::limit($hit->content, 240),
                ])->all();
                $send(['type' => 'sources', 'sources' => $sources]);

                // 3) Reenviamos cada pedacito que genera el LLM (y lo juntamos para guardarlo)
                $answer = '';
                foreach ($rag->answer($user, $question, $plan) as $piece) {
                    $answer .= $piece;
                    $send(['type' => 'token', 'text' => $piece]);
                }

                $seconds = round(microtime(true) - $start, 1);

                // Se guarda solo la respuesta completa: un corte a mitad no ensucia la memoria
                $conversation->messages()->create([
                    'role' => Message::ASSISTANT,
                    'content' => $answer,
                    'sources' => $sources,
                    'search_query' => $understanding->searchesDocuments() ? $understanding->searchQuery : null,
                    'seconds' => $seconds,
                ]);

                $send(['type' => 'done', 'seconds' => $seconds]);
            } catch (Throwable $e) {
                // Los headers (200) ya se enviaron, así que no podemos devolver un 500:
                // avisamos con un evento de error y dejamos el detalle en el log.
                report($e);
                $send(['type' => 'error', 'message' => 'No pude generar la respuesta. Intenta de nuevo.']);
            }
        }, 200, [
            'Content-Type' => 'application/x-ndjson',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no', // evita que un proxy (nginx) acumule el stream
        ]);
    }
}
