<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RagAnswerer;
use Illuminate\Console\Command;

/**
 * Herramienta de desarrollo: preguntarle a tus documentos desde la consola.
 * Uso: php artisan rag:ask "¿cuántos días de vacaciones tengo?"
 */
class AskQuestion extends Command
{
    protected $signature = 'rag:ask
        {question : Pregunta en lenguaje natural}
        {--user= : ID del usuario (por defecto, el primero)}';

    protected $description = 'Pregunta a tus documentos (búsqueda híbrida + LLM) desde la consola';

    public function handle(RagAnswerer $rag): int
    {
        $user = $this->option('user')
            ? User::findOrFail($this->option('user'))
            : User::firstOrFail();

        $question = $this->argument('question');

        // 1) Fuentes primero (así se ve qué le pasamos al modelo)
        $hits = $rag->retrieve($user, $question);

        $this->info('Fuentes:');
        foreach ($hits->values() as $i => $h) {
            $this->line(sprintf('  [%d] %s, pág. %d', $i + 1, $h->documentName, $h->page));
        }

        // 2) Respuesta en vivo, pedacito a pedacito
        $this->newLine();
        $this->info('Respuesta:');

        $start = microtime(true);

        foreach ($rag->stream($question, $hits) as $piece) {
            $this->output->write($piece); // write (sin salto de línea) = efecto "escribiendo"
        }

        $this->newLine(2);
        $this->comment(sprintf('(%.1f s)', microtime(true) - $start));

        return self::SUCCESS;
    }
}