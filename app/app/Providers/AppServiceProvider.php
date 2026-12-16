<?php

namespace App\Providers;

use App\Services\Llm\ChatModel;     // NUEVO
use App\Services\Llm\OllamaChat;    // NUEVO
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;       // NUEVO

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // ── NUEVO ─────────────────────────────────────────────────────
        // Cuando alguien pida un ChatModel, Laravel entrega el que diga el .env.
        // Agregar Claude después = un "case" más aquí, sin tocar el resto.
        $this->app->bind(ChatModel::class, function () {
            return match (config('services.llm.provider')) {
                'ollama' => new OllamaChat(
                    baseUrl: config('services.ollama.url'),
                    model: config('services.ollama.model'),
                ),
                default => throw new InvalidArgumentException(
                    'LLM_PROVIDER no soportado: ' . config('services.llm.provider')
                ),
            };
        });
        // ──────────────────────────────────────────────────────────────
    }

    public function boot(): void
    {
        // (deja aquí lo que ya tenías, si había algo)
    }
}