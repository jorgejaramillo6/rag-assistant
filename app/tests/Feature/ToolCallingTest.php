<?php

/**
 * Modo "llamado a funciones": el modelo elige las herramientas, el código las ejecuta.
 * El modelo es falso (FakeChatModel): probamos lo que hace el CÓDIGO con cada decisión
 * posible del modelo, incluidas las malas (documentos ajenos, bucles, fallas).
 */

use App\Enums\ResourceAccess;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\User;
use App\Services\RagAnswerer;
use App\Services\ToolPlanner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeChatModel;

beforeEach(function () {
    Http::fake(['*/embed' => Http::response(['vectors' => [array_fill(0, 384, 0.1)]])]);

    $rrhh = DocumentCollection::factory()->create(['name' => 'Recursos Humanos']);
    $finanzas = DocumentCollection::factory()->create(['name' => 'Finanzas']);

    $this->politica = Document::factory()->for($rrhh, 'collection')->create(['original_name' => 'RH-POL-002_Politica_Vacaciones.pdf']);
    $this->informe = Document::factory()->for($finanzas, 'collection')->create(['original_name' => 'FI-INF-008_Informe_Presupuesto.pdf']);

    chunkFor($this->politica, 'Bono de vacaciones: 15 días hábiles.');
    chunkFor($this->informe, 'Presupuesto de Operaciones: 620 millones.');

    // Ve RRHH; NO ve Finanzas
    $this->user = User::factory()->withProfile([$rrhh->id => ResourceAccess::Read])->create();
});

function planWithTools(User $user, string $question, ?string $documentId = null)
{
    return app(RagAnswerer::class)->prepare($user, $question, documentId: $documentId, mode: 'tools');
}

it('el modelo elige buscar y el código ejecuta la búsqueda, dejando traza', function () {
    $fake = useModel(new FakeChatModel(toolReplies: [
        [['buscar_en_documentos', ['consulta' => 'vacaciones días hábiles']]],
    ]));

    $plan = planWithTools($this->user, '¿cuántos días de vacaciones tengo?');

    expect($plan->understanding->intent)->toBe('documents')
        ->and($plan->understanding->searchQuery)->toBe('vacaciones días hábiles')
        ->and($plan->hits->pluck('documentId')->unique()->all())->toBe([$this->politica->id])
        ->and($plan->trace[0])->toMatchArray(['tool' => 'buscar_en_documentos', 'results' => 1]);

    // En la segunda vuelta el modelo recibió el resultado de su herramienta
    $tool = collect($fake->toolCalls[1]['messages'])->firstWhere('role', 'tool');
    expect($tool['content'])->toContain('Bono de vacaciones');
});

it('aunque el modelo pida un documento ajeno, la búsqueda no lo abre', function () {
    useModel(new FakeChatModel(toolReplies: [
        [['buscar_en_documentos', ['consulta' => 'presupuesto operaciones', 'documento' => 'FI-INF-008']]],
    ]));

    $plan = planWithTools($this->user, '¿cuál es el presupuesto de Operaciones?');

    expect($plan->document)->toBeNull()
        ->and($plan->hits->pluck('documentId')->all())->not->toContain($this->informe->id);
});

it('un documento ajeno elegido en el chat deja la búsqueda vacía, diga lo que diga el modelo', function () {
    useModel(new FakeChatModel(toolReplies: [
        [['buscar_en_documentos', ['consulta' => 'presupuesto']]],
    ]));

    $plan = planWithTools($this->user, '¿cuál es el presupuesto?', $this->informe->id);

    expect($plan->hits)->toBeEmpty();
});

it('listar_documentos responde el catálogo solo con los documentos del usuario', function () {
    useModel(new FakeChatModel(toolReplies: [
        [['listar_documentos', []]],
    ]));

    $plan = planWithTools($this->user, '¿qué documentos puedo ver?');

    expect($plan->understanding->intent)->toBe('catalog')
        ->and($plan->catalog->pluck('id')->all())->toBe([$this->politica->id]);
});

it('si el modelo no usa herramientas decide el flujo fijo (charla: no se busca)', function () {
    useModel(new FakeChatModel(json: ['intent' => 'smalltalk', 'question' => 'hola', 'search_query' => 'hola'], toolReplies: [[]]));

    $plan = planWithTools($this->user, 'hola');

    expect($plan->understanding->intent)->toBe('smalltalk')
        ->and($plan->hits)->toBeEmpty()
        ->and($plan->trace[0]['tool'])->toBe('sin_herramientas');
    Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/embed'));
});

it('si el modelo no usa herramientas en una pregunta de datos, el flujo fijo igual busca', function () {
    useModel(new FakeChatModel(json: ['intent' => 'documents', 'question' => 'x', 'search_query' => 'vacaciones'], toolReplies: [[]]));

    $plan = planWithTools($this->user, '¿cuántos días de vacaciones tengo?');

    expect($plan->understanding->intent)->toBe('documents')
        ->and($plan->hits->pluck('documentId')->all())->toContain($this->politica->id);
});

it('el bucle está acotado: vueltas y herramientas por vuelta tienen máximo', function () {
    $loop = [
        ['buscar_en_documentos', ['consulta' => 'a']],
        ['buscar_en_documentos', ['consulta' => 'b']],
        ['buscar_en_documentos', ['consulta' => 'c']], // tercera de la vuelta: se ignora
    ];
    $fake = useModel(new FakeChatModel(toolReplies: array_fill(0, 10, $loop)));

    $plan = planWithTools($this->user, 'pregunta que nunca termina');

    expect($fake->toolCalls)->toHaveCount(ToolPlanner::MAX_ROUNDS)
        ->and($plan->trace)->toHaveCount(ToolPlanner::MAX_ROUNDS * ToolPlanner::MAX_CALLS_PER_ROUND);
});

it('si el modelo falla se usa el flujo fijo y queda registrado', function () {
    useModel(new FakeChatModel(
        json: ['intent' => 'documents', 'question' => 'x', 'search_query' => 'vacaciones'],
        toolReplies: [new RuntimeException('Ollama no responde')],
    ));

    $plan = planWithTools($this->user, '¿cuántos días de vacaciones tengo?');

    expect($plan->trace[0]['tool'])->toBe('fallback')
        ->and($plan->hits)->not->toBeEmpty();
});
