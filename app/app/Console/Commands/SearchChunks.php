<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\HybridSearch;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Herramienta de desarrollo: probar la búsqueda sin frontend.
 * Uso: php artisan rag:search "¿cuánto es el sueldo?"
 */
class SearchChunks extends Command
{
    protected $signature = 'rag:search
        {query : Pregunta en lenguaje natural}
        {--user= : ID del usuario (por defecto, el primero)}
        {--limit=5 : Cuántos resultados mostrar}';

    protected $description = 'Prueba la búsqueda híbrida (vectores + palabras) desde la consola';

    public function handle(HybridSearch $search): int
    {
        $user = $this->option('user')
            ? User::findOrFail($this->option('user'))
            : User::firstOrFail();

        $hits = $search->search($user, $this->argument('query'), (int) $this->option('limit'));

        if ($hits->isEmpty()) {
            $this->warn('Sin resultados.');
            return self::SUCCESS;
        }

        $this->table(
            ['#', 'Score', 'Sem.', 'Pal.', 'Pág.', 'Fragmento'],
            $hits->values()->map(fn ($h, $i) => [
                $i + 1,
                number_format($h->score, 4),
                $h->semanticRank ?? '—',   // — = no apareció en esa búsqueda
                $h->keywordRank ?? '—',
                $h->page,
                Str::limit(preg_replace('/\s+/', ' ', $h->content), 70),
            ]),
        );

        return self::SUCCESS;
    }
}