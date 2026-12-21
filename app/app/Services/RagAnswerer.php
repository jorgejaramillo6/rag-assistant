<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\User;
use App\Services\Llm\ChatModel;
use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * El asistente, en tres pasos:
 *
 *   ① ENTENDER   QueryUnderstanding: ¿charla o pregunta? ¿cómo buscarla?
 *   ② BUSCAR     búsqueda híbrida con la pregunta original Y con la reescrita, fusionadas
 *   ③ RESPONDER  solo con los fragmentos encontrados, citando [n]
 */
class RagAnswerer
{
    private const SYSTEM_PROMPT = <<<'TXT'
        Eres un asistente que responde preguntas sobre los documentos del usuario.

        Reglas:
        1. Responde SOLO con la información de los fragmentos entregados. No uses conocimiento propio.
        2. Después de cada afirmación, cita el fragmento entre corchetes, por ejemplo [1] o [2][3].
        3. Si los fragmentos no contienen la respuesta, di exactamente: "No encontré esa información en tus documentos."
        4. Responde en español, de forma clara y breve (máximo 5 oraciones).
        5. Escribe oraciones completas con tus palabras: no copies filas de tablas ni encabezados.

        Ejemplo: si un fragmento dice "Operaciones 620 672 +8,4%" bajo "Presupuesto Real Variación",
        responde: "El presupuesto de Operaciones fue de $620 millones y el gasto real, $672 millones [1]."
        TXT;

    private const SMALL_TALK_PROMPT = <<<'TXT'
        Eres el asistente de documentos de una empresa. El usuario te saludó, te agradeció o te
        preguntó qué puedes hacer. Responde en español, cordial y MUY breve (máximo 2 oraciones):
        - Si saluda o pregunta qué haces: di que respondes preguntas sobre los documentos de sus
          recursos (nombra los recursos, NO enumeres documentos) y sugiere UNA pregunta concreta
          sobre el tema de uno de los documentos de ejemplo.
        - Si agradece o se despide: responde con amabilidad en una sola oración, sin nombrar recursos.
        - Si no tiene recursos: dile que pida acceso a un administrador.
        No respondas preguntas de datos ni inventes información de los documentos.
        TXT;

    /** Cuántos candidatos aporta cada búsqueda a la fusión. */
    private const FUSION_POOL = 10;

    private const RRF_K = 60;

    public function __construct(
        private HybridSearch $search,
        private ChatModel $llm, // ← Laravel entrega OllamaChat (ver AppServiceProvider)
        private QueryUnderstanding $understanding,
        private DocumentAccess $access,
        private ToolPlanner $tools,
    ) {}

    /**
     * Pasos ① y ②. $understand=false se salta el paso ① (para comparar en rag:eval).
     *
     * Alcance: $documentId es el documento que el usuario eligió en el chat (click).
     * Si no eligió, pero el mensaje NOMBRA uno de sus documentos ("FI-INF-008"),
     * se busca solo en ese. En ambos casos SearchScope solo puede achicar: un id
     * ajeno no da acceso, deja la búsqueda vacía (ver DocumentAccess).
     *
     * @param  list<array{role: string, content: string}>  $history  Conversación previa (memoria)
     */
    public function prepare(User $user, string $question, int $limit = 5, bool $understand = true, array $history = [], ?string $documentId = null, ?string $mode = null): AnswerPlan
    {
        // Modo "llamado a funciones": el modelo elige las herramientas (ver ToolPlanner)
        if ($understand && ($mode ?? config('services.assistant.mode')) === 'tools') {
            return $this->tools->plan($this, $user, $question, $limit, $history, $documentId);
        }

        $document = $documentId !== null
            ? $this->ownDocument($user, $documentId)
            : $this->mentionedDocument($user, $question);

        $understanding = $understand
            ? $this->understanding->understand($question, $history)
            : Understanding::fallback($question);

        // Con un documento en la mira, "¿qué dice este archivo…?" es una pregunta sobre él, no el catálogo
        if ($understanding->isCatalog() && ($documentId !== null || $document !== null)) {
            $understanding = new Understanding(Understanding::DOCUMENTS, $understanding->question, $understanding->searchQuery, $understanding->fallback);
        }

        if ($understanding->isCatalog()) {
            return new AnswerPlan($understanding, collect(), catalog: $this->catalogDocuments($user, $question));
        }

        if ($understanding->isSmallTalk()) {
            return new AnswerPlan($understanding, collect()); // charla: no se busca
        }

        $scope = new SearchScope(documentId: $documentId ?? $document?->id);

        // Se busca con la pregunta COMPLETA: en un seguimiento ("¿y los extralegales?")
        // la original sola no dice de qué se habla.
        return new AnswerPlan(
            $understanding,
            $this->retrieve($user, $understanding->question, $limit, $scope->documentId ? $scope : null, $understanding->searchQuery),
            $document,
        );
    }

    /** Un documento listo del usuario por su id; null si no existe o no lo puede ver. */
    public function ownDocument(User $user, string $documentId): ?Document
    {
        return $this->readyDocuments($user)->firstWhere('id', $documentId);
    }

    /**
     * Documento que el mensaje nombra por su código ("FI-INF-008") o por su título completo.
     * Se busca SOLO entre los documentos del usuario: nombrar uno ajeno no lo encuentra.
     */
    public function mentionedDocument(User $user, string $question): ?Document
    {
        $text = $this->normalize($question);
        preg_match_all('/\b[a-z]{2,3}-[a-z]{2,4}-\d{3}\b/', $text, $matches);

        return $this->readyDocuments($user)->first(function (Document $document) use ($text, $matches) {
            $title = $this->normalize($document->title());

            return in_array(Str::before($title, ' '), $matches[0], true)
                || (mb_strlen($title) >= 12 && str_contains($text, $title));
        });
    }

    /**
     * Paso ② por sí solo. Con $searchQuery hace DOS búsquedas (original y reescrita)
     * y las fusiona con RRF: un fragmento que aparece arriba en ambas gana.
     * Así la reescritura solo puede AGREGAR candidatos: lo que encontraba la
     * pregunta original sigue en juego aunque el modelo reescriba mal.
     *
     * @return Collection<int, SearchHit>
     */
    public function retrieve(User $user, string $question, int $limit = 5, ?SearchScope $scope = null, ?string $searchQuery = null): Collection
    {
        $original = $this->search->search($user, $question, self::FUSION_POOL, $scope);

        if ($searchQuery === null || $this->same($searchQuery, $question)) {
            return $original->take($limit)->values();
        }

        $rewritten = $this->search->search($user, $searchQuery, self::FUSION_POOL, $scope);

        $scores = [];
        $hits = [];
        foreach ([$original, $rewritten] as $list) {
            foreach ($list->values() as $rank => $hit) {
                $scores[$hit->chunkId] = ($scores[$hit->chunkId] ?? 0) + 1 / (self::RRF_K + $rank + 1);
                $hits[$hit->chunkId] ??= $hit;
            }
        }
        arsort($scores);

        return collect(array_keys($scores))
            ->take($limit)
            ->map(fn (int $id) => $hits[$id])
            ->values();
    }

    /**
     * Paso ③: redacta en streaming (charla o respuesta con fuentes).
     *
     * @return Generator<int, string>
     */
    public function answer(User $user, string $question, AnswerPlan $plan): Generator
    {
        if ($plan->understanding->isSmallTalk()) {
            yield from $this->smallTalk($user, $question);

            return;
        }

        if ($plan->understanding->isCatalog()) {
            yield $this->catalogText($plan->catalog ?? collect());

            return;
        }

        // El modelo que redacta recibe la pregunta completa, no el "¿y los extralegales?"
        yield from $this->stream($plan->understanding->question, $plan->hits);
    }

    /**
     * Respuesta con fuentes.
     *
     * @param  Collection<int, SearchHit>  $hits
     * @return Generator<int, string>
     */
    public function stream(string $question, Collection $hits): Generator
    {
        // Sin fragmentos no tiene sentido llamar al modelo (solo inventaría)
        if ($hits->isEmpty()) {
            yield 'No encontré esa información en tus documentos.';

            return;
        }

        // "yield from" re-entrega cada pedacito que produce el LLM
        yield from $this->llm->stream(self::SYSTEM_PROMPT, [
            ['role' => 'user', 'content' => $this->buildPrompt($question, $hits)],
        ]);
    }

    /**
     * "¿Qué documentos puedo ver?": la lista sale de la BASE DE DATOS, no del modelo.
     * Es instantánea, no puede inventar documentos y usa la misma regla de acceso
     * que la búsqueda. Si nombra un recurso que puede ver, se muestra solo ese.
     *
     * @return Collection<int, Document>
     */
    public function catalogDocuments(User $user, string $question): Collection
    {
        $documents = $this->readyDocuments($user);

        // "¿qué hay en Finanzas?" → solo Finanzas. Un recurso ajeno nunca está en la lista.
        $named = $documents->filter(fn (Document $d) => str_contains($this->normalize($question), $this->normalize($d->collection->name)));

        return ($named->isNotEmpty() ? $named : $documents)
            ->sortBy(fn (Document $d) => [$d->collection->name, $d->original_name])
            ->values();
    }

    /** El catálogo como texto (lo que lee rag:ask; el chat lo dibuja como lista clickeable). */
    private function catalogText(Collection $documents): string
    {
        $groups = $documents->groupBy(fn (Document $d) => $d->collection->name);

        if ($groups->isEmpty()) {
            return 'Todavía no tienes documentos disponibles. Pide acceso a un recurso al administrador.';
        }

        $total = $groups->sum(fn ($docs) => $docs->count());
        $lines = [sprintf('Puedes consultar %d %s:', $total, $total === 1 ? 'documento' : 'documentos')];

        foreach ($groups as $name => $docs) {
            $lines[] = '';
            $lines[] = $name;
            foreach ($docs as $document) {
                $lines[] = '• '.$document->title();
            }
        }

        $lines[] = '';
        $lines[] = 'Pregúntame lo que necesites sobre cualquiera de ellos.';

        return implode("\n", $lines);
    }

    /** Documentos listos que el usuario puede ver (la regla de acceso de siempre). */
    private function readyDocuments(User $user): Collection
    {
        return $this->access->documents($user)
            ->where('status', DocumentStatus::Ready)
            ->with('collection:id,name')
            ->orderBy('original_name')
            ->get();
    }

    private function normalize(string $text): string
    {
        return Str::lower(Str::ascii(trim($text)));
    }

    /** Saludo / agradecimiento: el modelo conoce SOLO los recursos y documentos del usuario. */
    private function smallTalk(User $user, string $question): Generator
    {
        $resources = $this->access->collections($user)->pluck('name');
        // Unos pocos títulos, solo para que la pregunta de ejemplo sea real (no inventada)
        $documents = $this->readyDocuments($user)->shuffle()->take(3)->map(fn (Document $d) => $d->title());

        $context = sprintf(
            "Nombre del usuario: %s\nRecursos a los que tiene acceso: %s\nDocumentos de ejemplo: %s\n\nMensaje: %s",
            Str::before($user->name, ' '),
            $resources->isEmpty() ? 'ninguno' : $resources->implode(', '),
            $documents->isEmpty() ? 'ninguno' : $documents->implode('; '),
            $question,
        );

        yield from $this->llm->stream(self::SMALL_TALK_PROMPT, [
            ['role' => 'user', 'content' => $context],
        ]);
    }

    private function same(string $a, string $b): bool
    {
        return $this->normalize($a) === $this->normalize($b);
    }

    /**
     * Arma el mensaje con los fragmentos numerados:
     *
     *   [1] (Contrato.pdf, pág. 5)
     *   La remuneración mensual será de...
     *
     *   Pregunta: ¿cuánto me pagan?
     */
    private function buildPrompt(string $question, Collection $hits): string
    {
        $fragments = $hits->values()
            ->map(fn (SearchHit $h, int $i) => sprintf(
                "[%d] (%s, pág. %d)\n%s",
                $i + 1,
                $h->documentName,
                $h->page,
                trim($h->content),
            ))
            ->implode("\n\n");

        return "Fragmentos:\n\n{$fragments}\n\nPregunta: {$question}";
    }
}
