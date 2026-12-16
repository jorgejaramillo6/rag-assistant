<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Cliente del servicio ML para generar embeddings.
 *
 * La pregunta del usuario DEBE convertirse en vector con el MISMO modelo
 * que usamos para los chunks; si no, los vectores no son comparables.
 */
class EmbeddingClient
{
    /** Vector (384 números) de un solo texto. */
    public function embed(string $text): array
    {
        return $this->embedMany([$text])[0];
    }

    /** Vectores de varios textos en una sola llamada (máx. 256). */
    public function embedMany(array $texts): array
    {
        return Http::timeout(30)
            ->post(config('services.ml.url') . '/embed', ['texts' => $texts])
            ->throw()            // si el ML falla, excepción (no seguimos con datos malos)
            ->json('vectors');   // respuesta: { model, dim, vectors: [[...], ...] }
    }
}