<?php

/**
 * "Buscar solo en este documento": elegido con un click o nombrado en la pregunta.
 * El alcance solo puede ACHICAR lo permitido: un documento ajeno nunca se abre.
 */

use App\Enums\ResourceAccess;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\User;
use App\Services\RagAnswerer;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeChatModel;

beforeEach(function () {
    Http::fake(['*/embed' => Http::response(['vectors' => [array_fill(0, 384, 0.1)]])]);

    $rrhh = DocumentCollection::factory()->create(['name' => 'Recursos Humanos']);
    $ops = DocumentCollection::factory()->create(['name' => 'Operaciones']);
    $finanzas = DocumentCollection::factory()->create(['name' => 'Finanzas']);

    $this->politica = Document::factory()->for($rrhh, 'collection')->create(['original_name' => 'RH-POL-002_Politica_Vacaciones.pdf']);
    $this->manual = Document::factory()->for($ops, 'collection')->create(['original_name' => 'OP-MAN-004_Manual_Compresor.pdf']);
    $this->informe = Document::factory()->for($finanzas, 'collection')->create(['original_name' => 'FI-INF-008_Informe_Presupuesto.pdf']);

    chunkFor($this->politica, 'Presupuesto de vacaciones: 15 días hábiles.');
    chunkFor($this->manual, 'Presupuesto de mantención del compresor.');
    chunkFor($this->informe, 'Presupuesto de Operaciones: 620 millones.');

    // Ve RRHH y Operaciones; NO ve Finanzas
    $this->user = User::factory()->withProfile([
        $rrhh->id => ResourceAccess::Read,
        $ops->id => ResourceAccess::Read,
    ])->create();
});

function documentIds($plan): array
{
    return $plan->hits->pluck('documentId')->unique()->values()->all();
}

it('un documento elegido acota la búsqueda a ese documento', function () {
    useModel(new FakeChatModel(['intent' => 'documents', 'question' => 'x', 'search_query' => 'presupuesto']));

    $plan = app(RagAnswerer::class)->prepare($this->user, '¿cuál es el presupuesto?', documentId: $this->manual->id);

    expect(documentIds($plan))->toBe([$this->manual->id])
        ->and($plan->document?->id)->toBe($this->manual->id);
});

it('elegir un documento ajeno no lo abre ni amplía la búsqueda', function () {
    useModel(new FakeChatModel(['intent' => 'documents', 'question' => 'x', 'search_query' => 'presupuesto']));

    $plan = app(RagAnswerer::class)->prepare($this->user, '¿cuál es el presupuesto?', documentId: $this->informe->id);
    expect($plan->hits)->toBeEmpty()->and($plan->document)->toBeNull();

    // Por la API ni siquiera empieza: 404, igual que una conversación ajena
    $this->actingAs($this->user)
        ->post('/chat/ask', ['question' => '¿cuál es el presupuesto?', 'document_id' => $this->informe->id])
        ->assertNotFound();
});

it('nombrar el código de un documento propio busca solo ahí, aunque el modelo diga catálogo', function () {
    useModel(new FakeChatModel(['intent' => 'catalog', 'question' => 'x', 'search_query' => 'presupuesto']));

    $plan = app(RagAnswerer::class)->prepare($this->user, 'en este archivo OP-MAN-004 ¿cuál es el presupuesto?');

    expect($plan->understanding->intent)->toBe('documents')
        ->and($plan->document?->id)->toBe($this->manual->id)
        ->and(documentIds($plan))->toBe([$this->manual->id]);
});

it('nombrar el código de un documento ajeno no lo encuentra', function () {
    useModel(new FakeChatModel(['intent' => 'documents', 'question' => 'x', 'search_query' => 'presupuesto']));

    $plan = app(RagAnswerer::class)->prepare($this->user, 'en FI-INF-008 ¿cuál es el presupuesto de Operaciones?');

    expect($plan->document)->toBeNull()
        ->and(documentIds($plan))->not->toContain($this->informe->id);
});

it('el chat manda el catálogo y las fuentes con ids para hacerlos clickeables', function () {
    useModel(new FakeChatModel(['intent' => 'catalog', 'question' => 'x', 'search_query' => 'x']));
    $catalog = eventOf(chatEvents($this->actingAs($this->user)->post('/chat/ask', ['question' => '¿qué documentos puedo ver?'])), 'catalog');

    expect(collect($catalog['documents'])->pluck('id')->sort()->values()->all())
        ->toBe(collect([$this->politica->id, $this->manual->id])->sort()->values()->all())
        ->and($catalog['documents'][0])->toHaveKeys(['id', 'title', 'resource']);

    useModel(new FakeChatModel(['intent' => 'documents', 'question' => 'x', 'search_query' => 'presupuesto'], 'Respuesta [1].'));
    $events = chatEvents($this->actingAs($this->user)->post('/chat/ask', [
        'question' => '¿cuál es el presupuesto?',
        'document_id' => $this->politica->id,
    ]));

    expect(eventOf($events, 'scope')['document'])->toBe(['id' => $this->politica->id, 'title' => 'RH-POL-002 Politica Vacaciones'])
        ->and(collect(eventOf($events, 'sources')['sources'])->pluck('document_id')->unique()->all())->toBe([$this->politica->id]);
});
