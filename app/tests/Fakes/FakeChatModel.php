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

    /**
     * @param  array<string, mixed>|Throwable  $json  Lo que devuelve json() (o la excepción que lanza)
     */
    public function __construct(
        private array|Throwable $json = [],
        private string $text = 'respuesta de prueba',
    ) {}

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
