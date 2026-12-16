<?php

namespace App\Services;

use App\Models\User;
use App\Services\Llm\ChatModel;
use Generator;
use Illuminate\Support\Collection;

/**
 * El "cerebro" del RAG: busca fragmentos relevantes y le pide al LLM
 * que redacte una respuesta usando SOLO esos fragmentos, citándolos.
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
        TXT;

    public function __construct(
        private HybridSearch $search,
        private ChatModel $llm, // ← Laravel entrega OllamaChat (ver AppServiceProvider)
    ) {}

    /**
     * Paso 1: buscar. Lo separamos para poder mostrar las fuentes
     * ANTES de que el modelo empiece a escribir.
     *
     * @return Collection<int, SearchHit>
     */
    public function retrieve(User $user, string $question, int $limit = 5): Collection
    {
        return $this->search->search($user, $question, $limit);
    }

    /**
     * Paso 2: redactar la respuesta en streaming.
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