<?php

namespace App\Services;

/**
 * Lo que el usuario eligió en el chat para acotar la búsqueda.
 * null = sin restricción extra (busca en todo lo que tiene permitido).
 *
 * OJO: esto solo puede ACHICAR lo permitido, nunca agrandarlo.
 * Elegir una colección ajena no da acceso a ella (ver DocumentAccess).
 */
final readonly class SearchScope
{
    /**
     * @param  list<string>|null  $collectionIds
     */
    public function __construct(
        public ?array $collectionIds = null,
        public ?string $documentId = null,
    ) {}
}
