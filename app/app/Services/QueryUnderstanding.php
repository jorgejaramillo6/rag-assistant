<?php

namespace App\Services;

use App\Services\Llm\ChatModel;
use Illuminate\Support\Str;
use Throwable;

/**
 * Paso ① del asistente: entender el mensaje antes de buscar.
 *
 *   "hola"                           → charla: no se busca nada
 *   "¿qué documentos puedo ver?"     → catálogo: la lista sale de la base de datos
 *   "¿puedo trabajar desde mi casa?" → búsqueda extra: "teletrabajo trabajo remoto a distancia"
 *   "¿y los extralegales?" (después de preguntar por vacaciones)
 *                                    → "¿Cuántos días extralegales de vacaciones me dan?"
 *
 * El modelo no ve documentos ni recursos: solo el mensaje y la conversación.
 * Lo que devuelve no puede cambiar el acceso: la búsqueda aplica DocumentAccess siempre.
 */
class QueryUnderstanding
{
    /**
     * "catalog" solo se acepta si el mensaje habla de documentos/archivos/recursos.
     * Medido: el modelo de 3B clasificaba "¿cuál es el presupuesto del área de Operaciones?"
     * como catálogo (nombra un recurso). Ante la duda se BUSCA: equivocarse hacia buscar
     * cuesta poco; hacia catálogo deja al usuario sin respuesta.
     */
    private const CATALOG_WORDS = '/\b(documentos?|archivos?|recursos?|carpetas?|pdfs?|que hay|tengo acceso|puedo (ver|consultar))\b/u';

    /** Cuánto de cada respuesta anterior ve el modelo (para no llenar el contexto). */
    private const HISTORY_CHARS = 300;

    private const SYSTEM = <<<'TXT'
        Analizas el mensaje de un empleado ANTES de buscar en los documentos de su empresa.
        Responde solo con el JSON pedido:

        - intent: "smalltalk" SOLO si el mensaje es un saludo, un agradecimiento, una despedida o una
          pregunta sobre ti (qué puedes hacer, quién eres).
          "catalog" si pregunta QUÉ documentos o recursos tiene disponibles (qué documentos puedo ver,
          qué hay en Finanzas, qué archivos tengo).
          Cualquier pregunta sobre el CONTENIDO de los documentos es "documents", aunque no tenga
          relación con la empresa.
        - question: la pregunta completa, que se entienda SIN leer la conversación. Si el mensaje es de
          seguimiento ("¿y los extralegales?", "¿y eso cuánto es?"), completa el tema con la conversación
          previa. Si ya se entiende sola, cópiala tal cual.
        - search_query: palabras clave de "question" más sinónimos formales de esas mismas palabras.
          Usa también el término formal que usaría un reglamento o política (llegar tarde → atraso;
          sueldo → remuneración). Conserva nombres, códigos y números. NO agregues áreas, documentos ni
          temas que no estén en "question". Máximo 12 palabras. No respondas la pregunta.

        Ejemplos:
        "hola, ¿qué tal?" → {"intent":"smalltalk","question":"hola, ¿qué tal?","search_query":"hola"}
        "¿qué documentos puedo ver?" → {"intent":"catalog","question":"¿qué documentos puedo ver?","search_query":"documentos disponibles"}
        "¿qué hay en Finanzas?" → {"intent":"catalog","question":"¿qué hay en Finanzas?","search_query":"documentos Finanzas"}
        "¿qué dice el reglamento sobre los atrasos?" → {"intent":"documents","question":"¿qué dice el reglamento sobre los atrasos?","search_query":"reglamento atrasos impuntualidad"}
        "¿quién ganó el mundial?" → {"intent":"documents","question":"¿quién ganó el mundial?","search_query":"ganador mundial"}
        "¿puedo trabajar desde mi casa?" → {"intent":"documents","question":"¿puedo trabajar desde mi casa?","search_query":"trabajar desde casa teletrabajo trabajo remoto a distancia"}
        Conversación: Usuario: ¿cuántos días de vacaciones tengo? / Asistente: 15 días hábiles.
        "¿y los extralegales?" → {"intent":"documents","question":"¿cuántos días extralegales de vacaciones tengo?","search_query":"días extralegales vacaciones adicionales"}
        TXT;

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'intent' => ['type' => 'string', 'enum' => Understanding::INTENTS],
            'question' => ['type' => 'string'],
            'search_query' => ['type' => 'string'],
        ],
        'required' => ['intent', 'question', 'search_query'],
    ];

    public function __construct(private ChatModel $llm) {}

    /**
     * @param  list<array{role: string, content: string}>  $history  Mensajes anteriores (del más antiguo al más nuevo)
     */
    public function understand(string $question, array $history = []): Understanding
    {
        try {
            $data = $this->llm->json(self::SYSTEM, $this->prompt($question, $history), self::SCHEMA);
        } catch (Throwable $e) {
            // Ollama caído, timeout o JSON inválido: no bloqueamos la respuesta
            report($e);

            return Understanding::fallback($question);
        }

        // Sin conversación previa no hay nada que completar: se usa la pregunta
        // tal cual (el modelo a veces "mejora" preguntas que no lo necesitan).
        $standalone = $history === [] ? $question : $this->clean($data['question'] ?? null, $question);

        return new Understanding(
            intent: $this->intent($data['intent'] ?? null, $standalone),
            question: $standalone,
            searchQuery: $this->clean($data['search_query'] ?? null, $standalone),
        );
    }

    /** Cualquier valor inesperado, o un "catalog" dudoso, se trata como pregunta de datos. */
    private function intent(mixed $intent, string $question): string
    {
        if (! in_array($intent, Understanding::INTENTS, true)) {
            return Understanding::DOCUMENTS;
        }

        if ($intent === Understanding::CATALOG && ! preg_match(self::CATALOG_WORDS, Str::lower(Str::ascii($question)))) {
            return Understanding::DOCUMENTS;
        }

        return $intent;
    }

    /** @param list<array{role: string, content: string}> $history */
    private function prompt(string $question, array $history): string
    {
        if ($history === []) {
            return "Mensaje: {$question}";
        }

        $lines = array_map(
            fn (array $m) => ($m['role'] === 'user' ? 'Usuario: ' : 'Asistente: ').Str::limit(str_replace("\n", ' ', $m['content']), self::HISTORY_CHARS),
            $history,
        );

        return "Conversación previa:\n".implode("\n", $lines)."\n\nMensaje: {$question}";
    }

    /** Texto del modelo, o el valor por defecto si viene vacío o absurdamente largo. */
    private function clean(mixed $value, string $default): string
    {
        $text = trim((string) $value);

        return $text === '' || mb_strlen($text) > 300 ? $default : $text;
    }
}
