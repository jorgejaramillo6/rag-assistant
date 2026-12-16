<?php

namespace App\Http\Controllers;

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
     *   {"type":"sources","sources":[...]}   ← primero, las fuentes encontradas
     *   {"type":"token","text":"..."}         ← muchas veces, pedacitos de texto
     *   {"type":"done","seconds":1.4}         ← al final
     *   {"type":"error","message":"..."}      ← solo si algo falla a mitad de camino
     */
    public function ask(Request $request, RagAnswerer $rag): StreamedResponse
    {
        // La validación ocurre ANTES de abrir el stream:
        // si falla, el navegador recibe un 422 normal.
        $data = $request->validate([
            'question' => ['required', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $question = $data['question'];

        return response()->stream(function () use ($rag, $user, $question) {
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

            try {
                // 1) Búsqueda híbrida: los fragmentos que va a leer el modelo
                $hits = $rag->retrieve($user, $question);

                // 2) Enviamos las fuentes ANTES de la respuesta.
                //    El número n coincide con el [n] que usa el prompt.
                $send([
                    'type' => 'sources',
                    'sources' => $hits->values()->map(fn (SearchHit $hit, int $i) => [
                        'n' => $i + 1,
                        'document' => $hit->documentName,
                        'page' => $hit->page,
                        'excerpt' => Str::limit($hit->content, 240),
                    ])->all(),
                ]);

                // 3) Reenviamos cada pedacito que genera el LLM
                foreach ($rag->stream($question, $hits) as $piece) {
                    $send(['type' => 'token', 'text' => $piece]);
                }

                $send(['type' => 'done', 'seconds' => round(microtime(true) - $start, 1)]);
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