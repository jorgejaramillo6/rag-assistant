<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RagAnswerer;
use App\Services\SearchHit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class EvaluateRag extends Command
{
    protected $signature = 'rag:eval
        {--user= : ID del usuario dueño de los documentos (por defecto, el primero)}
        {--file=eval/questions.json : Set de preguntas, relativo a la raíz de Laravel}
        {--k=5 : Cuántas fuentes recupera la búsqueda}
        {--retrieval-only : Solo evalúa la búsqueda, sin llamar al LLM (mucho más rápido)}
        {--label=run : Nombre de esta corrida (ej: baseline, stemming, qwen7b)}';

    protected $description = 'Evalúa la calidad del RAG con un set de preguntas de respuesta conocida';

    // La frase de rechazo del SYSTEM_PROMPT, ya normalizada (sin tildes, minúsculas)
    private const REFUSAL = 'no encontre esa informacion';

    public function handle(RagAnswerer $rag): int
    {
        $user = $this->option('user')
            ? User::findOrFail($this->option('user'))
            : User::firstOrFail();

        $path = base_path($this->option('file'));
        if (! File::exists($path)) {
            $this->error("No existe el archivo {$path}");

            return self::FAILURE;
        }

        $cases = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $k = (int) $this->option('k');
        $withLlm = ! $this->option('retrieval-only');

        $this->info(sprintf('Evaluando %d preguntas (k=%d, LLM=%s)…', count($cases), $k, $withLlm ? 'sí' : 'no'));

        $results = [];
        $bar = $this->output->createProgressBar(count($cases));

        foreach ($cases as $case) {
            $results[] = $this->evaluateCase($rag, $user, $case, $k, $withLlm);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->printTable($results);
        $summary = $this->summarize($results, $k);
        $this->printSummary($summary);
        $this->printFailures($results);
        $this->save($summary, $results);

        return self::SUCCESS;
    }

    /** Corre UNA pregunta: búsqueda (+ LLM opcional) y calcula sus métricas. */
    private function evaluateCase(RagAnswerer $rag, User $user, array $case, int $k, bool $withLlm): array
    {
        $question = $case['question'];
        $expectedPages = $case['pages'] ?? [];
        $expectedTexts = $case['answer_contains'] ?? [];
        $answerable = $expectedPages !== []; // sin páginas = pregunta fuera de tema

        $start = microtime(true);

        // --- 1) Búsqueda ---
        $hits = $rag->retrieve($user, $question, $k);
        $pages = $hits->map(fn (SearchHit $h) => $h->page)->values()->all();

        // Posición (1..k) de la primera fuente que cae en una página esperada
        $rank = null;
        foreach ($pages as $pos => $page) {
            if (in_array($page, $expectedPages)) {
                $rank = $pos + 1;
                break;
            }
        }

        // --- 2) LLM (opcional) ---
        $answer = null;
        $correct = null; // null = no se mide
        $cited = null;
        $refused = null;

        if ($withLlm) {
            // Juntamos todos los pedacitos del stream en un solo texto
            $answer = implode('', iterator_to_array($rag->stream($question, $hits), false));
            $normalized = $this->normalize($answer);
            $refused = str_contains($normalized, self::REFUSAL);

            if ($answerable) {
                if ($expectedTexts !== []) {
                    $correct = collect($expectedTexts)
                        ->contains(fn (string $t) => str_contains($normalized, $this->normalize($t)));
                }
                $cited = (bool) preg_match('/\[\d+\]/', $answer);
            } else {
                $correct = $refused; // fuera de tema: lo correcto es negarse
            }
        }

        return [
            'question' => $question,
            'answerable' => $answerable,
            'expected_pages' => $expectedPages,
            'retrieved_pages' => $pages,
            'rank' => $rank,
            'answer' => $answer,
            'correct' => $correct,
            'cited' => $cited,
            'refused' => $refused,
            'seconds' => round(microtime(true) - $start, 1),
        ];
    }

    /** Minúsculas y sin tildes: "Remuneración" y "remuneracion" cuentan igual. */
    private function normalize(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    private function printTable(array $results): void
    {
        $mark = fn (?bool $v) => $v === null ? '—' : ($v ? '✓' : '✗');

        $this->table(
            ['#', 'Pregunta', 'Búsqueda', 'Páginas', 'Exacta', 'Cita', 'Seg.'],
            collect($results)->map(fn (array $r, int $i) => [
                $i + 1,
                Str::limit($r['question'], 45),
                ! $r['answerable'] ? '—' : ($r['rank'] ? "✓ #{$r['rank']}" : '✗'),
                implode(',', $r['retrieved_pages']),
                $mark($r['correct']),
                $mark($r['cited']),
                $r['seconds'],
            ])->all(),
        );
    }

    /** Calcula las métricas globales de la corrida. */
    private function summarize(array $results, int $k): array
    {
        $all = collect($results);
        $answerable = $all->where('answerable', true);
        $outOfScope = $all->where('answerable', false);

        $pct = fn (int $n, int $total) => $total > 0 ? round(100 * $n / $total) : null;

        // Exactitud solo donde se pudo medir (había answer_contains)
        $measured = $answerable->whereNotNull('correct');
        // Citas: solo cuando el modelo SÍ respondió (no tiene sentido citar un rechazo)
        $responded = $answerable->whereNotNull('cited')->where('refused', false);

        return [
            'label' => $this->option('label'),
            'date' => now()->toDateTimeString(),
            'model' => config('services.llm.provider').':'.config('services.ollama.model'),
            'k' => $k,
            'questions' => $all->count(),
            "recall@{$k}" => $pct($answerable->whereNotNull('rank')->count(), $answerable->count()),
            'mrr' => $answerable->count() > 0
                ? round($answerable->avg(fn ($r) => $r['rank'] ? 1 / $r['rank'] : 0), 2)
                : null,
            'accuracy' => $pct($measured->where('correct', true)->count(), $measured->count()),
            'citation_rate' => $pct($responded->where('cited', true)->count(), $responded->count()),
            'refusal_ok' => $pct($outOfScope->where('correct', true)->count(), $outOfScope->whereNotNull('correct')->count()),
            'avg_seconds' => round($all->avg('seconds'), 1),
        ];
    }

    private function printSummary(array $s): void
    {
        $show = fn ($v, string $suffix = '%') => $v === null ? '—' : $v.$suffix;

        $this->info("Resumen ({$s['label']} · {$s['model']})");
        $this->table(['Métrica', 'Valor'], [
            ["Recall@{$s['k']} (búsqueda)", $show($s["recall@{$s['k']}"])],
            ['MRR (búsqueda)', $show($s['mrr'], '')],
            ['Exactitud (LLM)', $show($s['accuracy'])],
            ['Tasa de citas (LLM)', $show($s['citation_rate'])],
            ['Rechazo correcto (fuera de tema)', $show($s['refusal_ok'])],
            ['Tiempo promedio', $show($s['avg_seconds'], ' s')],
        ]);
    }

    /** Muestra las respuestas que fallaron, para entender POR QUÉ. */
    private function printFailures(array $results): void
    {
        $failed = collect($results)->filter(
            fn ($r) => ($r['answerable'] && ! $r['rank']) || $r['correct'] === false
        );

        if ($failed->isEmpty()) {
            return;
        }

        $this->warn('Fallos:');
        foreach ($failed as $r) {
            $this->line("• {$r['question']}");
            $this->line('  esperaba págs. ['.implode(',', $r['expected_pages']).'] · obtuvo ['.implode(',', $r['retrieved_pages']).']');
            if ($r['answer'] !== null) {
                $this->line('  respuesta: '.Str::limit(str_replace("\n", ' ', $r['answer']), 200));
            }
        }
        $this->newLine();
    }

    /** Guarda la corrida en storage/app/eval/ para comparar antes vs después. */
    private function save(array $summary, array $results): void
    {
        $dir = storage_path('app/eval');
        File::ensureDirectoryExists($dir);

        $file = $dir.'/'.now()->format('Ymd-His').'-'.Str::slug($summary['label']).'.json';
        File::put($file, json_encode(
            ['summary' => $summary, 'results' => $results],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE,
        ));

        $this->info('Guardado en '.str_replace(base_path().'/', '', $file));
    }
}