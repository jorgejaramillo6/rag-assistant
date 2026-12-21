<?php

use App\Models\Document;
use App\Services\Llm\ChatModel;
use App\Services\QueryUnderstanding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Pgvector\Laravel\Vector;
use Tests\Fakes\FakeChatModel;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Agrega un fragmento (todos con el mismo vector: estos tests no miden relevancia). */
function chunkFor(Document $document, string $content): void
{
    $document->chunks()->create([
        'page' => 1,
        'chunk_index' => $document->chunks()->count(),
        'content' => $content,
        'embedding' => new Vector(array_fill(0, 384, 0.1)),
    ]);
}

/** Usa $fake como modelo de lenguaje (para entender y para redactar), sin Ollama. */
function useModel(FakeChatModel $fake): FakeChatModel
{
    app()->instance(ChatModel::class, $fake);
    app()->when(QueryUnderstanding::class)->needs(ChatModel::class)->give(fn () => $fake);

    return $fake;
}

/** Los eventos NDJSON que mandó el stream del chat. */
function chatEvents(TestResponse $response): array
{
    return array_map(
        fn (string $line) => json_decode($line, true),
        array_values(array_filter(explode("\n", $response->streamedContent()))),
    );
}

function eventOf(array $events, string $type): ?array
{
    return collect($events)->firstWhere('type', $type);
}
