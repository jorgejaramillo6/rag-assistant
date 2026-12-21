<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Collection;

/**
 * Lo que se decidió antes de redactar: qué se entendió y qué fragmentos se leerán.
 * Se separa de la respuesta para poder mostrar las fuentes ANTES de que el modelo escriba.
 */
final readonly class AnswerPlan
{
    /**
     * @param  Collection<int, SearchHit>  $hits
     * @param  Collection<int, Document>|null  $catalog
     */
    public function __construct(
        public Understanding $understanding,
        public Collection $hits,
        public ?Document $document = null,  // documento al que se acotó la búsqueda (elegido o nombrado)
        public ?Collection $catalog = null, // documentos a listar (intención catálogo)
        public array $trace = [],            // modo herramientas: cada paso (herramienta, argumentos, ms)
    ) {}
}
