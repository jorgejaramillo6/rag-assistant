<?php

namespace Tests\Fakes;

use App\Services\Llm\ChatModel;
use Generator;
use Throwable;

/**
 * Modelo de lenguaje falso para tests: respuestas fijas, sin Ollama.
 * Guarda lo que recibió para poder revisarlo en los asserts.
 */
class FakeChatModel implements ChatModel
{
    /** @var list<array{system: string, prompt: string, schema: array}> */
    public array $jsonCalls = [];

    /** @var list<array{system: string, messages: array}> */
    public array $streamCalls = [];

    /** @var list<array{system: string, messages: array, tools: array}> */
    public array $toolCalls = [];

    /**
     * @param  array<string, mixed>|Throwable  $json  Lo que devuelve json() (o la excepción que lanza)
     * @param  list<array|Throwable>  $toolReplies  Lo que devuelve tools() en cada llamada, en orden.
     *                                              Cada uno: lista de [nombre, argumentos], o una excepción.
     */
    public function __construct(
        private array|Throwable $json = [],
        private string $text = 'respuesta de prueba',
        private array $toolReplies = [],
    ) {}

    public function tools(string $system, array $messages, array $tools): array
    {
        $this->toolCalls[] = compact('system', 'messages', 'tools');

        // Sin más respuestas preparadas: el modelo "decide" no usar herramientas
        $reply = array_shift($this->toolReplies) ?? [];

        if ($reply instanceof Throwable) {
            throw $reply;
        }

        return [
            'content' => '',
            'tool_calls' => array_map(fn (array $c) => ['name' => $c[0], 'arguments' => $c[1] ?? []], $reply),
        ];
    }

    public function json(string $system, string $prompt, array $schema): array
    {
        $this->jsonCalls[] = compact('system', 'prompt', 'schema');

        if ($this->json instanceof Throwable) {
            throw $this->json;
        }

        return $this->json;
    }

    public function stream(string $system, array $messages): Generator
    {
        $this->streamCalls[] = compact('system', 'messages');

        yield $this->text;
    }
}
