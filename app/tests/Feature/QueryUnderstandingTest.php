<?php

/**
 * Paso ① del asistente: entender la pregunta antes de buscar.
 * El modelo se reemplaza por FakeChatModel: probamos lo que hace el CÓDIGO con
 * cada respuesta posible del modelo (incluidas las malas), no al modelo.
 */

use App\Enums\ResourceAccess;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\User;
use App\Services\Llm\OllamaChat;
use App\Services\RagAnswerer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeChatModel;

beforeEach(function () {
    Http::fake(['*/embed' => Http::response(['vectors' => [array_fill(0, 384, 0.1)]])]);

    $this->rrhh = DocumentCollection::factory()->create(['name' => 'Recursos Humanos']);
    $this->ops = DocumentCollection::factory()->create(['name' => 'Operaciones']);
    $this->finanzas = DocumentCollection::factory()->create(['name' => 'Finanzas']);

    $this->politica = Document::factory()->for($this->rrhh, 'collection')->create();
    $this->manual = Document::factory()->for($this->ops, 'collection')->create();
    $this->gastos = Document::factory()->for($this->finanzas, 'collection')->create();

    chunkFor($this->politica, 'Las vacaciones son de quince días hábiles.');
    chunkFor($this->manual, 'Las vacaciones del turno se coordinan con el supervisor.');
    chunkFor($this->gastos, 'Las vacaciones no tienen viático.');

    // Ve RRHH y Operaciones; NO ve Finanzas
    $this->user = User::factory()->withProfile([
        $this->rrhh->id => ResourceAccess::Read,
        $this->ops->id => ResourceAccess::Read,
    ])->create();
});

it('un saludo no busca en los documentos y responde con charla', function () {
    $fake = useModel(new FakeChatModel(
        ['intent' => 'smalltalk', 'search_query' => 'hola'],
        '¡Hola! Puedo ayudarte con Recursos Humanos y Operaciones.',
    ));
    $rag = app(RagAnswerer::class);

    $plan = $rag->prepare($this->user, 'hola');
    $answer = implode('', iterator_to_array($rag->answer($this->user, 'hola', $plan), false));

    expect($plan->hits)->toBeEmpty()
        ->and($answer)->toContain('Puedo ayudarte');
    Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/embed'));

    // La charla solo conoce los recursos del usuario, nunca uno ajeno
    $context = $fake->streamCalls[0]['messages'][0]['content'];
    expect($context)->toContain('Recursos Humanos')->not->toContain('Finanzas');
});

it('el modelo no ve documentos ni recursos: solo el mensaje', function () {
    $fake = useModel(new FakeChatModel(['intent' => 'documents', 'search_query' => 'vacaciones']));

    app(RagAnswerer::class)->prepare($this->user, '¿cuántos días de vacaciones tengo?');

    expect($fake->jsonCalls[0]['prompt'])->toBe('Mensaje: ¿cuántos días de vacaciones tengo?');
});

it('la búsqueda reescrita también respeta la regla de acceso', function () {
    // El modelo "reescribe" hacia el contenido de Finanzas, que el usuario no ve
    useModel(new FakeChatModel(['intent' => 'documents', 'search_query' => 'viático vacaciones finanzas']));

    $plan = app(RagAnswerer::class)->prepare($this->user, '¿las vacaciones tienen viático?');

    expect($plan->hits->pluck('documentId')->unique()->sort()->values()->all())
        ->toBe(collect([$this->politica->id, $this->manual->id])->sort()->values()->all());
});

it('si el modelo falla, el asistente sigue respondiendo con la pregunta original', function () {
    useModel(new FakeChatModel(new RuntimeException('Ollama no responde')));

    $plan = app(RagAnswerer::class)->prepare($this->user, '¿cuántos días de vacaciones tengo?');

    expect($plan->understanding->fallback)->toBeTrue()
        ->and($plan->understanding->searchQuery)->toBe('¿cuántos días de vacaciones tengo?')
        ->and($plan->hits)->not->toBeEmpty();
});

it('OllamaChat pide la salida con el esquema JSON y temperatura 0', function () {
    Http::fake(['*/api/chat' => Http::response(['message' => ['content' => '{"intent":"documents"}']])]);

    $result = (new OllamaChat('http://ollama:11434', 'qwen2.5:3b'))->json('sistema', 'pregunta', ['type' => 'object']);

    expect($result)->toBe(['intent' => 'documents']);
    Http::assertSent(fn (Request $r) => $r['format'] === ['type' => 'object']
        && $r['stream'] === false
        && $r['options']['temperature'] === 0);
});

it('"¿qué documentos puedo ver?" lista desde la base de datos solo los documentos del usuario', function () {
    $fake = useModel(new FakeChatModel(['intent' => 'catalog', 'question' => 'x', 'search_query' => 'x']));
    $this->politica->update(['original_name' => 'RH-POL-002_Politica_Vacaciones.pdf']);
    $this->manual->update(['original_name' => 'OP-MAN-004_Manual_Compresor.pdf']);
    $this->gastos->update(['original_name' => 'FI-POL-007_Rendicion_Gastos.pdf']);
    Document::factory()->pending()->for($this->rrhh, 'collection')->create(['original_name' => 'Borrador_en_proceso.pdf']);

    $rag = app(RagAnswerer::class);
    $plan = $rag->prepare($this->user, '¿qué documentos puedo ver?');
    $answer = implode('', iterator_to_array($rag->answer($this->user, '¿qué documentos puedo ver?', $plan), false));

    expect($plan->hits)->toBeEmpty()
        ->and($answer)->toContain('Puedes consultar 2 documentos')
        ->toContain('RH-POL-002 Politica Vacaciones')
        ->toContain('OP-MAN-004 Manual Compresor')
        ->not->toContain('FI-POL-007')     // recurso ajeno
        ->not->toContain('Borrador')       // aún no está listo
        ->and($fake->streamCalls)->toBeEmpty(); // no se llamó al modelo para redactar
    Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/embed'));
});

it('el catálogo de un recurso nombrado muestra solo ese, y nombrar uno ajeno no lo revela', function () {
    useModel(new FakeChatModel(['intent' => 'catalog', 'question' => 'x', 'search_query' => 'x']));
    $this->manual->update(['original_name' => 'OP-MAN-004_Manual_Compresor.pdf']);
    $this->gastos->update(['original_name' => 'FI-POL-007_Rendicion_Gastos.pdf']);
    $rag = app(RagAnswerer::class);

    $ops = implode('', iterator_to_array($rag->answer($this->user, '¿qué hay en operaciones?', $rag->prepare($this->user, '¿qué hay en operaciones?')), false));
    $fin = implode('', iterator_to_array($rag->answer($this->user, '¿qué hay en Finanzas?', $rag->prepare($this->user, '¿qué hay en Finanzas?')), false));

    expect($ops)->toContain('Puedes consultar 1 documento:')->toContain('OP-MAN-004')
        ->and($fin)->not->toContain('FI-POL-007')->not->toContain('Rendicion');
});

it('un "catálogo" sin hablar de documentos se trata como pregunta de datos y busca', function () {
    // El modelo confunde "nombra un recurso" con "pide la lista de documentos"
    useModel(new FakeChatModel(['intent' => 'catalog', 'question' => 'x', 'search_query' => 'presupuesto operaciones']));

    $plan = app(RagAnswerer::class)->prepare($this->user, '¿cuál es el presupuesto del área de Operaciones?');

    expect($plan->understanding->intent)->toBe('documents')
        ->and($plan->hits)->not->toBeEmpty();
});
