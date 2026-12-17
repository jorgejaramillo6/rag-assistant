<?php

namespace App\Services\Llm;

use Generator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Implementación de ChatModel usando Ollama (modelo local).
 *
 * Ollama responde en "NDJSON": una línea JSON por cada pedacito de texto:
 *   {"message":{"content":"La"},"done":false}
 *   {"message":{"content":" multa"},"done":false}
 *   ...
 *   {"done":true}
 */
class OllamaChat implements ChatModel
{
    public function __construct(
        private string $baseUrl,
        private string $model,
    ) {}

    public function json(string $system, string $prompt, array $schema): array
    {
        $response = Http::timeout(30)
            ->post($this->baseUrl.'/api/chat', [
                'model' => $this->model,
                'stream' => false,
                // Ollama restringe la generación para que la salida cumpla el esquema
                'format' => $schema,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'options' => [
                    'temperature' => 0, // clasificar, no crear: misma entrada → misma salida
                    'num_ctx' => 4096,
                ],
            ])
            ->throw();

        return json_decode($response->json('message.content') ?? '', true, flags: JSON_THROW_ON_ERROR);
    }

    public function stream(string $system, array $messages): Generator
    {
        $response = Http::timeout(120)
            ->withOptions(['stream' => true]) // no esperar la respuesta completa
            ->post($this->baseUrl.'/api/chat', [
                'model' => $this->model,
                'stream' => true,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ...$messages,
                ],
                'options' => [
                    // Baja "creatividad": en RAG queremos que se apegue al texto
                    'temperature' => 0.2,
                    'num_ctx' => 4096,
                ],
            ])
            ->throw();

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';

        // Leemos el stream a medida que llega y lo cortamos por líneas
        while (! $body->eof()) {
            $buffer .= $body->read(1024);

            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);

                if ($line === '') {
                    continue;
                }

                $event = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

                if (isset($event['error'])) {
                    throw new RuntimeException('Ollama: '.$event['error']);
                }

                $text = $event['message']['content'] ?? '';
                if ($text !== '') {
                    yield $text; // ← entrega este pedacito y sigue leyendo
                }

                if ($event['done'] ?? false) {
                    return;
                }
            }
        }
    }
}
