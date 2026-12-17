<?php

namespace App\Services\Llm;

use Generator;

/**
 * Contrato que cumple cualquier LLM (Ollama, Claude, ...).
 * El resto de la app solo conoce esta interfaz, nunca la implementación.
 */
interface ChatModel
{
    /**
     * Genera una respuesta en streaming.
     *
     * @param  string  $system  Instrucciones generales (reglas del asistente)
     * @param  list<array{role: string, content: string}>  $messages  Conversación
     * @return Generator<int, string> Va entregando el texto en pedacitos
     */
    public function stream(string $system, array $messages): Generator;

    /**
     * Pide una respuesta ESTRUCTURADA: el modelo está obligado a devolver un
     * JSON que cumple $schema (JSON Schema). Se usa para "entender" la pregunta,
     * donde necesitamos campos que el código pueda leer, no texto libre.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function json(string $system, string $prompt, array $schema): array;
}
