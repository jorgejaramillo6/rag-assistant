<?php

/**
 * Memoria del chat: las conversaciones se guardan, el paso "entender" recibe
 * los mensajes anteriores y nadie puede leer la conversación de otra persona.
 */

use App\Enums\ResourceAccess;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\Message;
use App\Models\User;
use App\Services\QueryUnderstanding;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeChatModel;

beforeEach(function () {
    Http::fake(['*/embed' => Http::response(['vectors' => [array_fill(0, 384, 0.1)]])]);

    $rrhh = DocumentCollection::factory()->create(['name' => 'Recursos Humanos']);
    chunkFor(Document::factory()->for($rrhh, 'collection')->create(), 'Vacaciones: 15 días hábiles y 3 días extralegales.');

    $this->user = User::factory()->withProfile([$rrhh->id => ResourceAccess::Read])->create();
});

it('guarda la pregunta y la respuesta completa en una conversación nueva', function () {
    useModel(new FakeChatModel(['intent' => 'documents', 'question' => 'x', 'search_query' => 'vacaciones'], 'Tienes 15 días hábiles [1].'));

    $events = chatEvents($this->actingAs($this->user)->post('/chat/ask', ['question' => '¿Cuántos días de vacaciones tengo?']));

    $conversation = Conversation::findOrFail(eventOf($events, 'conversation')['id']);
    expect($conversation->user_id)->toBe($this->user->id)
        ->and($conversation->title)->toBe('¿Cuántos días de vacaciones tengo?')
        ->and($conversation->messages->pluck('role')->all())->toBe([Message::USER, Message::ASSISTANT])
        ->and($conversation->messages[1]->content)->toBe('Tienes 15 días hábiles [1].')
        ->and($conversation->messages[1]->sources)->toHaveCount(1);
});

it('una pregunta de seguimiento recibe la conversación previa y se responde completa', function () {
    $fake = useModel(new FakeChatModel(
        ['intent' => 'documents', 'question' => '¿Cuántos días extralegales de vacaciones tengo?', 'search_query' => 'días extralegales vacaciones'],
        'Tienes 3 días extralegales [1].',
    ));
    $conversation = $this->user->conversations()->create(['title' => 'Vacaciones']);
    $conversation->messages()->create(['role' => Message::USER, 'content' => '¿Cuántos días de vacaciones tengo?']);
    $conversation->messages()->create(['role' => Message::ASSISTANT, 'content' => 'Tienes 15 días hábiles [1].']);

    $events = chatEvents($this->actingAs($this->user)->post('/chat/ask', [
        'question' => '¿y los extralegales?',
        'conversation_id' => $conversation->id,
    ]));

    // El paso "entender" vio la conversación anterior…
    expect($fake->jsonCalls[0]['prompt'])
        ->toContain('Usuario: ¿Cuántos días de vacaciones tengo?')
        ->toContain('Asistente: Tienes 15 días hábiles')
        ->toEndWith('Mensaje: ¿y los extralegales?');

    // …y el modelo que redacta recibió la pregunta COMPLETA, no "¿y los extralegales?"
    expect($fake->streamCalls[0]['messages'][0]['content'])->toContain('Pregunta: ¿Cuántos días extralegales de vacaciones tengo?')
        ->and(eventOf($events, 'understanding')['question'])->toBe('¿Cuántos días extralegales de vacaciones tengo?')
        ->and($conversation->messages()->count())->toBe(4);
});

it('nadie puede continuar ni leer la conversación de otra persona', function () {
    useModel(new FakeChatModel(['intent' => 'documents', 'question' => 'x', 'search_query' => 'x']));
    $ajena = User::factory()->withProfile()->create()->conversations()->create(['title' => 'Privada']);
    $ajena->messages()->create(['role' => Message::USER, 'content' => 'Mi sueldo es secreto']);

    $this->actingAs($this->user)
        ->post('/chat/ask', ['question' => '¿qué dije antes?', 'conversation_id' => $ajena->id])
        ->assertNotFound();

    expect($ajena->messages()->count())->toBe(1);
});

it('sin conversación previa se usa la pregunta tal cual aunque el modelo la cambie', function () {
    useModel(new FakeChatModel(['intent' => 'documents', 'question' => 'otra pregunta inventada', 'search_query' => 'vacaciones']));

    $understanding = app(QueryUnderstanding::class)->understand('¿Cuántos días de vacaciones tengo?');

    expect($understanding->question)->toBe('¿Cuántos días de vacaciones tengo?');
});

it('la memoria incluye solo los últimos 3 intercambios', function () {
    $conversation = $this->user->conversations()->create(['title' => 'Larga']);
    foreach (range(1, 5) as $i) {
        $conversation->messages()->create(['role' => Message::USER, 'content' => "pregunta {$i}"]);
        $conversation->messages()->create(['role' => Message::ASSISTANT, 'content' => "respuesta {$i}"]);
    }

    $history = $conversation->history(3);

    expect($history)->toHaveCount(6)
        ->and($history[0])->toBe(['role' => 'user', 'content' => 'pregunta 3'])
        ->and($history[5])->toBe(['role' => 'assistant', 'content' => 'respuesta 5']);
});
