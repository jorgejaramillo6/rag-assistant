<?php

namespace App\Services;

/**
 * Un resultado de búsqueda. "readonly" = inmutable: una vez creado no cambia.
 * Guardamos ambos rankings para poder analizar la calidad en el Paso 8.
 */
final readonly class SearchHit
{
    public function __construct(
        public int $chunkId,
        public string $documentId,
        public string $documentName,
        public int $page,
        public string $content,
        public float $score,          // puntaje RRF combinado
        public ?int $semanticRank,    // posición en la búsqueda por vectores (null = no apareció)
        public ?int $keywordRank,     // posición en la búsqueda por palabras (null = no apareció)
    ) {}
}