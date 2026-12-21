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

    /**
     * LLAMADO A FUNCIONES: se le describen herramientas al modelo y él decide
     * cuál usar y con qué argumentos. El modelo NO las ejecuta: devuelve su
     * elección y el código la ejecuta (con la regla de acceso de siempre).
     *
     * @param  list<array<string, mixed>>  $messages  Conversación (incluye resultados de herramientas)
     * @param  list<array<string, mixed>>  $tools  Herramientas en formato JSON Schema
     * @return array{content: string, tool_calls: list<array{name: string, arguments: array<string, mixed>}>}
     */
    public function tools(string $system, array $messages, array $tools): array;
}
