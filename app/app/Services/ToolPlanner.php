<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use App\Services\Llm\ChatModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Modo "llamado a funciones": en vez de un flujo fijo (entender → buscar),
 * el MODELO decide qué herramienta usar y con qué argumentos.
 *
 *   pregunta → modelo: "llamar buscar_en_documentos(consulta: 'bono escolar')"
 *            → código: ejecuta la búsqueda (con DocumentAccess) y le devuelve los fragmentos
 *            → modelo: ¿otra herramienta? (máximo MAX_ROUNDS vueltas)
 *            → la respuesta la redacta RagAnswerer con las citas de siempre
 *
 * Límites (lo que separa un agente útil de uno descontrolado):
 *   - Máximo MAX_ROUNDS vueltas y MAX_CALLS_PER_ROUND herramientas por vuelta.
 *   - Las herramientas solo LEEN y aplican la regla de acceso: el modelo elige
 *     qué buscar, nunca qué puede ver el usuario.
 *   - Si el modelo falla (caído, timeout, respuesta inválida), se usa el flujo fijo.
 *   - Cada paso queda en la traza (qué herramienta, con qué argumentos, cuánto
 *     tardó, cuántos resultados) y en el log "rag.tools" (observabilidad).
 */
class ToolPlanner
{
    public const MAX_ROUNDS = 2;

    public const MAX_CALLS_PER_ROUND = 2;

    /** Cuánto de cada fragmento ve el modelo al decidir (no necesita el texto completo). */
    private const PREVIEW_CHARS = 300;

    private const SYSTEM = <<<'TXT'
        Eres el asistente de documentos de una empresa. Decides qué herramienta usar; NO respondes tú.
        - Si el mensaje pregunta algo sobre el CONTENIDO de los documentos (datos, reglas, montos,
          plazos, procedimientos), usa buscar_en_documentos con palabras clave y sinónimos formales.
          Si es un seguimiento ("¿y los extralegales?"), completa la consulta con la conversación.
        - Si pregunta QUÉ documentos o recursos tiene, usa listar_documentos.
        - Si solo saluda, agradece o se despide, no uses herramientas.
        Ante la duda, busca.
        TXT;

    private const TOOLS = [
        [
            'type' => 'function',
            'function' => [
                'name' => 'buscar_en_documentos',
                'description' => 'Busca fragmentos en los documentos del usuario. Úsala para cualquier pregunta sobre su contenido.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'consulta' => ['type' => 'string', 'description' => 'Palabras clave y sinónimos de lo que se busca'],
                        'documento' => ['type' => 'string', 'description' => 'Código o título del documento, solo si el usuario lo nombró (ej: FI-INF-008)'],
                    ],
                    'required' => ['consulta'],
                ],
            ],
        ],
        [
            'type' => 'function',
            'function' => [
                'name' => 'listar_documentos',
                'description' => 'Lista los documentos que el usuario puede consultar, agrupados por recurso (área).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'recurso' => ['type' => 'string', 'description' => 'Nombre del recurso, solo si el usuario lo nombró (ej: Finanzas)'],
                    ],
                ],
            ],
        ],
    ];

    public function __construct(private ChatModel $llm) {}

    /**
     * @param  list<array{role: string, content: string}>  $history
     */
    public function plan(RagAnswerer $rag, User $user, string $question, int $limit, array $history, ?string $documentId): AnswerPlan
    {
        $started = microtime(true);
        $trace = [];

        try {
            $state = $this->run($rag, $user, $question, $limit, $history, $documentId, $trace);
        } catch (Throwable $e) {
            // Agente caído o respuesta inválida: el flujo fijo sigue funcionando
            report($e);
            $trace[] = ['tool' => 'fallback', 'arguments' => ['error' => Str::limit($e->getMessage(), 120)], 'results' => 0, 'ms' => 0];
            $this->log($user, $question, $trace, $started);
            $plan = $rag->prepare($user, $question, $limit, history: $history, documentId: $documentId, mode: 'workflow');

            return new AnswerPlan($plan->understanding, $plan->hits, $plan->document, $plan->catalog, $trace);
        }

        // Protección medida: el 3B casi nunca llamaba herramientas ("¿cuánto es el bono
        // escolar?" → respondía con otra pregunta) y el recall caía a 19%. Si el modelo
        // no usa ninguna herramienta, NO se asume charla: decide el flujo fijo.
        if ($trace === []) {
            $trace[] = ['tool' => 'sin_herramientas', 'arguments' => [], 'results' => 0, 'ms' => 0];
            $this->log($user, $question, $trace, $started);
            $plan = $rag->prepare($user, $question, $limit, history: $history, documentId: $documentId, mode: 'workflow');

            return new AnswerPlan($plan->understanding, $plan->hits, $plan->document, $plan->catalog, $trace);
        }

        $this->log($user, $question, $trace, $started);

        [$hits, $catalog, $document, $queries] = $state;
        $intent = $queries !== [] ? Understanding::DOCUMENTS : Understanding::CATALOG;

        return new AnswerPlan(
            new Understanding($intent, $question, $queries[0] ?? $question),
            $hits->take($limit)->values(),
            $document,
            $catalog,
            $trace,
        );
    }

    /**
     * El bucle acotado. Devuelve [hits, catálogo, documento, consultas] y llena $trace.
     *
     * @return array{0: Collection<int, SearchHit>, 1: Collection<int, Document>|null, 2: ?Document, 3: list<string>}
     */
    private function run(RagAnswerer $rag, User $user, string $question, int $limit, array $history, ?string $documentId, array &$trace): array
    {
        $messages = [
            ...array_map(fn (array $m) => ['role' => $m['role'], 'content' => $m['content']], $history),
            ['role' => 'user', 'content' => $question],
        ];

        $hits = collect();
        $catalog = null;
        $queries = [];
        // Documento elegido en el chat: manda sobre lo que diga el modelo (solo puede achicar)
        $chosen = $documentId !== null ? $rag->ownDocument($user, $documentId) : null;
        $document = $chosen;

        for ($round = 1; $round <= self::MAX_ROUNDS; $round++) {
            $reply = $this->llm->tools(self::SYSTEM, $messages, self::TOOLS);
            $calls = array_slice($reply['tool_calls'], 0, self::MAX_CALLS_PER_ROUND);

            if ($calls === []) {
                break; // el modelo ya no pide más herramientas
            }

            $messages[] = [
                'role' => 'assistant',
                'content' => $reply['content'],
                'tool_calls' => array_map(fn (array $c) => ['function' => $c], $calls),
            ];

            foreach ($calls as $call) {
                $start = microtime(true);
                $args = $call['arguments'];

                switch ($call['name']) {
                    case 'buscar_en_documentos':
                        $query = trim((string) ($args['consulta'] ?? '')) ?: $question;
                        $queries[] = $query;

                        // ¿En qué documento? El elegido en el chat; si no, el que nombre el
                        // modelo o la pregunta. mentionedDocument solo mira los del usuario.
                        if ($documentId === null) {
                            $document ??= $rag->mentionedDocument($user, (string) ($args['documento'] ?? ''))
                                ?? $rag->mentionedDocument($user, $question);
                        }
                        if ($documentId !== null && $chosen === null) {
                            $found = collect(); // eligió un documento que no puede ver: no se amplía
                        } else {
                            $scope = $document !== null ? new SearchScope(documentId: $document->id) : null;
                            // Se fusiona con la pregunta original: una mala consulta solo agrega candidatos
                            $found = $rag->retrieve($user, $question, $limit, $scope, $query);
                        }

                        $hits = $hits->merge($found)->unique(fn (SearchHit $h) => $h->chunkId)->values();
                        $result = $this->describeHits($found);
                        $count = $found->count();
                        break;

                    case 'listar_documentos':
                        $catalog = $rag->catalogDocuments($user, (string) ($args['recurso'] ?? $question));
                        $result = $catalog->isEmpty()
                            ? 'El usuario no tiene documentos disponibles.'
                            : $catalog->map(fn (Document $d) => "- {$d->title()} ({$d->collection->name})")->implode("\n");
                        $count = $catalog->count();
                        break;

                    default:
                        $result = "La herramienta {$call['name']} no existe.";
                        $count = 0;
                }

                $trace[] = [
                    'tool' => $call['name'],
                    'arguments' => $args,
                    'results' => $count,
                    'ms' => (int) round((microtime(true) - $start) * 1000),
                ];
                $messages[] = ['role' => 'tool', 'content' => $result, 'tool_name' => $call['name']];
            }
        }

        return [$hits, $catalog, $document, $queries];
    }

    /** Lo que el modelo ve de una búsqueda: fragmentos numerados y recortados. */
    private function describeHits(Collection $hits): string
    {
        if ($hits->isEmpty()) {
            return 'Sin resultados.';
        }

        return $hits->values()
            ->map(fn (SearchHit $h, int $i) => sprintf('[%d] %s, pág. %d: %s', $i + 1, $h->documentName, $h->page, Str::limit(trim($h->content), self::PREVIEW_CHARS)))
            ->implode("\n");
    }

    /** Observabilidad: una línea por pregunta con todos los pasos y el tiempo total. */
    private function log(User $user, string $question, array $trace, float $started): void
    {
        Log::info('rag.tools', [
            'user_id' => $user->id,
            'question' => Str::limit($question, 200),
            'steps' => $trace,
            'ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}
