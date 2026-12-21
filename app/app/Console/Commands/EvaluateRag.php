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
        {--retrieval-only : Solo evalúa la búsqueda, sin redactar respuestas (más rápido)}
        {--no-understand : Se salta el paso "entender la pregunta" (para comparar antes/después)}
        {--mode= : workflow (flujo fijo) o tools (llamado a funciones); por defecto, ASSISTANT_MODE}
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

        $understand = ! $this->option('no-understand');

        $this->info(sprintf('Evaluando %d preguntas (k=%d, entender=%s, redactar=%s)…', count($cases), $k, $understand ? 'sí' : 'no', $withLlm ? 'sí' : 'no'));

        $results = [];
        $bar = $this->output->createProgressBar(count($cases));

        foreach ($cases as $case) {
            $results[] = $this->evaluateCase($rag, $user, $case, $k, $withLlm, $understand, $this->option('mode'));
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
    private function evaluateCase(RagAnswerer $rag, User $user, array $case, int $k, bool $withLlm, bool $understand, ?string $mode): array
    {
        $question = $case['question'];
        $sources = $this->expectedSources($case);
        $expectedTexts = $case['answer_contains'] ?? [];
        $answerable = $sources !== []; // sin fuentes = pregunta fuera de tema

        $start = microtime(true);

        // --- 1) Entender + búsqueda (el mismo camino que usa el chat) ---
        // "history" = conversación previa, para preguntas de seguimiento ("¿y los extralegales?")
        $plan = $rag->prepare($user, $question, $k, $understand, $case['history'] ?? [], mode: $mode);
        $hits = $plan->hits->values();
        $retrieved = $hits->map(fn (SearchHit $h) => $this->label($h->documentName, $h->page))->all();

        // Posición (1..k) de la primera fuente que coincide en DOCUMENTO y página.
        // Con varios PDFs, "pág. 1" de cualquier documento ya no basta.
        $rank = null;
        foreach ($hits as $pos => $hit) {
            if ($this->matches($hit, $sources)) {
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
            $answer = implode('', iterator_to_array($rag->answer($user, $question, $plan), false));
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
            'understood_as' => $plan->understanding->question,
            'intent' => $plan->understanding->intent,
            'search_query' => $plan->understanding->searchQuery,
            'tools' => $plan->trace,
            'answerable' => $answerable,
            'expected' => collect($sources)
                ->flatMap(fn ($s) => array_map(fn ($p) => $this->label($s['document'] ?? '*', $p), $s['pages']))
                ->all(),
            'retrieved' => $retrieved,
            'rank' => $rank,
            'answer' => $answer,
            'correct' => $correct,
            'cited' => $cited,
            'refused' => $refused,
            'seconds' => round(microtime(true) - $start, 1),
        ];
    }

    /**
     * Fuentes esperadas de una pregunta. Formato:
     *   "sources": [{"document": "FI-INF-008", "pages": [1]}, ...]
     * "document" es un trozo del nombre del archivo. Varias fuentes = cualquiera
     * de ellas vale (ej: las vacaciones están en el contrato y en la política).
     * Formato antiguo {"pages": [5]} = esas páginas de cualquier documento.
     *
     * @return list<array{document?: string, pages: list<int>}>
     */
    private function expectedSources(array $case): array
    {
        if (isset($case['sources'])) {
            return $case['sources'];
        }

        return ($case['pages'] ?? []) === [] ? [] : [['pages' => $case['pages']]];
    }

    private function matches(SearchHit $hit, array $sources): bool
    {
        foreach ($sources as $s) {
            $sameDoc = ! isset($s['document']) || str_contains($hit->documentName, $s['document']);
            if ($sameDoc && in_array($hit->page, $s['pages'])) {
                return true;
            }
        }

        return false;
    }

    /** "FI-INF-008_Informe….pdf", 1 → "FI-INF-008:1" (corto para la tabla). */
    private function label(string $document, int $page): string
    {
        return Str::before($document, '_').':'.$page;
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
            ['#', 'Pregunta', 'Búsqueda', 'Fuente top', 'Exacta', 'Cita', 'Seg.'],
            collect($results)->map(fn (array $r, int $i) => [
                $i + 1,
                Str::limit($r['question'], 45),
                ! $r['answerable'] ? '—' : ($r['rank'] ? "✓ #{$r['rank']}" : '✗'),
                $r['retrieved'][0] ?? '—',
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
            'understand' => ! $this->option('no-understand'),
            'mode' => $this->option('mode') ?? config('services.assistant.mode'),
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
            $this->line("  entendió: {$r['intent']} · búsqueda: «{$r['search_query']}»");
            foreach ($r['tools'] ?? [] as $step) {
                $this->line(sprintf('  herramienta: %s(%s)', $step['tool'], json_encode($step['arguments'], JSON_UNESCAPED_UNICODE)));
            }
            $this->line('  esperaba ['.implode(', ', $r['expected']).'] · obtuvo ['.implode(', ', $r['retrieved']).']');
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
