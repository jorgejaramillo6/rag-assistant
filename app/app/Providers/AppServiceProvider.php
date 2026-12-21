<?php

namespace App\Providers;

use App\Services\Llm\ChatModel;
use App\Services\Llm\OllamaChat;
use App\Services\QueryUnderstanding;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Cuando alguien pida un ChatModel, Laravel entrega el que diga el .env.
        // Agregar Claude después = un "case" más aquí, sin tocar el resto.
        $this->app->bind(ChatModel::class, fn () => $this->chatModel(config('services.ollama.model')));

        // El paso "entender la pregunta" puede usar OTRO modelo (ej: uno más chico).
        $this->app->when(QueryUnderstanding::class)
            ->needs(ChatModel::class)
            ->give(fn () => $this->chatModel(
                config('services.ollama.understanding_model') ?: config('services.ollama.model'),
            ));
    }

    public function boot(): void
    {
        //
    }

    private function chatModel(string $model): ChatModel
    {
        return match (config('services.llm.provider')) {
            'ollama' => new OllamaChat(
                baseUrl: config('services.ollama.url'),
                model: $model,
            ),
            default => throw new InvalidArgumentException(
                'LLM_PROVIDER no soportado: '.config('services.llm.provider')
            ),
        };
    }
}
