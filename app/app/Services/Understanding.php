<?php

namespace App\Services;

/**
 * Lo que el asistente entendió de una pregunta ANTES de buscar.
 *
 * No incluye "en qué recurso buscar": se probó que el modelo lo infiriera y la
 * búsqueda empeoró de 100% a 48% de recall (elegía recursos equivocados).
 * El alcance lo decide el usuario (selector en el chat), no una suposición.
 */
final readonly class Understanding
{
    public const DOCUMENTS = 'documents';

    public const SMALL_TALK = 'smalltalk';

    public const CATALOG = 'catalog'; // "¿qué documentos puedo ver?": se responde desde la base de datos

    public const INTENTS = [self::DOCUMENTS, self::SMALL_TALK, self::CATALOG];

    public function __construct(
        public string $intent,         // documents | smalltalk | catalog
        public string $question,       // la pregunta completa, entendible sin la conversación
        public string $searchQuery,    // palabras clave + sinónimos para la búsqueda extra
        public bool $fallback = false, // true = el modelo falló y seguimos sin "entender"
    ) {}

    /** Si el paso de entender falla, el asistente sigue funcionando como antes. */
    public static function fallback(string $question): self
    {
        return new self(self::DOCUMENTS, $question, $question, fallback: true);
    }

    public function isSmallTalk(): bool
    {
        return $this->intent === self::SMALL_TALK;
    }

    public function isCatalog(): bool
    {
        return $this->intent === self::CATALOG;
    }

    /** Solo las preguntas de datos buscan fragmentos; charla y catálogo no. */
    public function searchesDocuments(): bool
    {
        return $this->intent === self::DOCUMENTS;
    }
}
