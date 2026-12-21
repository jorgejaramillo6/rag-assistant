<?php

/**
 * Tests de AISLAMIENTO de la búsqueda: un usuario nunca debe recibir
 * fragmentos de documentos que la regla de acceso no le permite.
 * (Regla en docs/DESIGN.md, implementada en App\Services\DocumentAccess.)
 */

use App\Enums\ResourceAccess;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\User;
use App\Services\HybridSearch;
use App\Services\SearchScope;
use Illuminate\Support\Facades\Http;
use Pgvector\Laravel\Vector;

/** Agrega un fragmento al documento (todos con el mismo vector: aquí no medimos relevancia). */
function addChunk(Document $document, string $content): void
{
    $document->chunks()->create([
        'page' => 1,
        'chunk_index' => $document->chunks()->count(),
        'content' => $content,
        'embedding' => new Vector(array_fill(0, 384, 0.1)),
    ]);
}

/** IDs de los documentos de donde salieron los resultados. */
function searchDocumentIds(User $user, ?SearchScope $scope = null): array
{
    return app(HybridSearch::class)
        ->search($user, '¿cuántos días de vacaciones tengo?', 10, $scope)
        ->pluck('documentId')
        ->unique()
        ->sort()
        ->values()
        ->all();
}

beforeEach(function () {
    // El servicio de embeddings es otro contenedor: en los tests lo simulamos.
    Http::fake([
        '*/embed' => Http::response(['vectors' => [array_fill(0, 384, 0.1)]]),
    ]);

    $this->rrhh = DocumentCollection::factory()->create(['name' => 'RRHH']);
    $this->ops = DocumentCollection::factory()->create(['name' => 'Operaciones']);

    $this->contrato = Document::factory()->for($this->rrhh, 'collection')->create();
    $this->manual = Document::factory()->for($this->ops, 'collection')->create();

    addChunk($this->contrato, 'El trabajador tendrá quince días hábiles de vacaciones.');
    addChunk($this->manual, 'Las vacaciones del equipo de mantención se coordinan con el supervisor.');
});

it('un lector solo encuentra fragmentos de sus colecciones', function () {
    $lector = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Read])->create();

    expect(searchDocumentIds($lector))->toBe([$this->contrato->id]);
});

it('un editor tampoco ve colecciones que no tiene asignadas', function () {
    $editor = User::factory()->withProfile([$this->ops->id => ResourceAccess::Manage])->create();

    expect(searchDocumentIds($editor))->toBe([$this->manual->id]);
});

it('un admin busca en todas las colecciones', function () {
    $admin = User::factory()->admin()->create();

    expect(searchDocumentIds($admin))
        ->toBe(collect([$this->contrato->id, $this->manual->id])->sort()->values()->all());
});

it('un usuario sin colecciones no encuentra nada y ni siquiera se calcula el embedding', function () {
    $nuevo = User::factory()->withProfile()->create();

    expect(searchDocumentIds($nuevo))->toBe([]);
    Http::assertNothingSent();
});

it('elegir en el chat una colección ajena no da acceso a ella', function () {
    $lector = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Read])->create();

    $scope = new SearchScope(collectionIds: [$this->ops->id]);

    expect(searchDocumentIds($lector, $scope))->toBe([]);
});

it('elegir en el chat un documento ajeno no da acceso a él', function () {
    $lector = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Read])->create();

    $scope = new SearchScope(documentId: $this->manual->id);

    expect(searchDocumentIds($lector, $scope))->toBe([]);
});

it('el alcance del chat achica la búsqueda a un documento', function () {
    $admin = User::factory()->admin()->create();

    $scope = new SearchScope(documentId: $this->contrato->id);

    expect(searchDocumentIds($admin, $scope))->toBe([$this->contrato->id]);
});

it('los documentos que no están listos no se buscan', function () {
    $admin = User::factory()->admin()->create();

    $enCola = Document::factory()->pending()->for($this->rrhh, 'collection')->create();
    addChunk($enCola, 'Vacaciones: borrador que todavía se está procesando.');

    expect(searchDocumentIds($admin))->not->toContain($enCola->id);
});
