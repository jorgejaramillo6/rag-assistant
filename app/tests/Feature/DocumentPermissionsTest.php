<?php

/**
 * Permisos sobre documentos vía HTTP: quién puede ver, subir y borrar.
 */

use App\Enums\ResourceAccess;
use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake();
    Queue::fake();

    $this->rrhh = DocumentCollection::factory()->create(['name' => 'RRHH']);
    $this->ops = DocumentCollection::factory()->create(['name' => 'Operaciones']);
});

function pdf(): UploadedFile
{
    return UploadedFile::fake()->create('reglamento.pdf', 120, 'application/pdf');
}

it('el listado solo muestra documentos de colecciones con acceso', function () {
    $visible = Document::factory()->for($this->rrhh, 'collection')->create();
    Document::factory()->for($this->ops, 'collection')->create();

    $lector = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Read])->create();

    $this->actingAs($lector)
        ->get('/documents')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('documents/index')
            ->has('documents', 1)
            ->where('documents.0.id', $visible->id)
            ->has('uploadCollections', 0) // un lector no puede subir
        );
});

it('un editor sube a su colección y el documento queda en cola', function () {
    $editor = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Manage])->create();

    $this->actingAs($editor)
        ->post('/documents', ['file' => pdf(), 'collection_id' => $this->rrhh->id])
        ->assertRedirect('/documents');

    $document = Document::sole();
    expect($document->collection_id)->toBe($this->rrhh->id)
        ->and($document->user_id)->toBe($editor->id);

    Queue::assertPushed(ProcessDocument::class);
});

it('un editor no puede subir a una colección ajena', function () {
    $editor = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Manage])->create();

    $this->actingAs($editor)
        ->post('/documents', ['file' => pdf(), 'collection_id' => $this->ops->id])
        ->assertForbidden();

    expect(Document::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('un lector no puede subir ni siquiera a su colección', function () {
    $lector = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Read])->create();

    $this->actingAs($lector)
        ->post('/documents', ['file' => pdf(), 'collection_id' => $this->rrhh->id])
        ->assertForbidden();
});

it('el mismo PDF no se puede subir dos veces a la misma colección', function () {
    $admin = User::factory()->admin()->create();
    $file = pdf();

    $this->actingAs($admin)->post('/documents', ['file' => $file, 'collection_id' => $this->rrhh->id]);
    $this->actingAs($admin)
        ->post('/documents', ['file' => $file, 'collection_id' => $this->rrhh->id])
        ->assertSessionHasErrors('file');

    expect(Document::count())->toBe(1);
});

it('un editor no puede borrar documentos de una colección ajena', function () {
    $ajeno = Document::factory()->for($this->ops, 'collection')->create();

    $editor = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Manage])->create();

    $this->actingAs($editor)
        ->delete("/documents/{$ajeno->id}")
        ->assertForbidden();

    expect(Document::find($ajeno->id))->not->toBeNull();
});

it('un editor puede borrar documentos de su colección', function () {
    $propio = Document::factory()->for($this->rrhh, 'collection')->create();

    $editor = User::factory()->withProfile([$this->rrhh->id => ResourceAccess::Manage])->create();

    $this->actingAs($editor)
        ->delete("/documents/{$propio->id}")
        ->assertRedirect('/documents');

    expect(Document::find($propio->id))->toBeNull();
});
