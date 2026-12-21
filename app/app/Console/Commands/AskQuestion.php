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
        {--user= : ID del usuario (por defecto, el primero)}
        {--mode= : workflow (flujo fijo) o tools (llamado a funciones); por defecto, ASSISTANT_MODE}';

    protected $description = 'Pregunta a tus documentos (búsqueda híbrida + LLM) desde la consola';

    public function handle(RagAnswerer $rag): int
    {
        $user = $this->option('user')
            ? User::findOrFail($this->option('user'))
            : User::firstOrFail();

        $question = $this->argument('question');

        $start = microtime(true);

        // 1) Qué entendió y qué fuentes encontró (así se ve qué le pasamos al modelo)
        $plan = $rag->prepare($user, $question, mode: $this->option('mode'));
        $u = $plan->understanding;

        $this->info('Entendido:');
        $this->line("  intención: {$u->intent}".($u->fallback ? ' (falló el paso de entender)' : ''));
        $this->line("  búsqueda:  {$u->searchQuery}");
        foreach ($plan->trace as $step) {
            $this->line(sprintf('  herramienta: %s(%s) → %d resultados, %d ms', $step['tool'], json_encode($step['arguments'], JSON_UNESCAPED_UNICODE), $step['results'], $step['ms']));
        }
        $this->newLine();

        $this->info('Fuentes:');
        foreach ($plan->hits->values() as $i => $h) {
            $this->line(sprintf('  [%d] %s, pág. %d', $i + 1, $h->documentName, $h->page));
        }

        // 2) Respuesta en vivo, pedacito a pedacito
        $this->newLine();
        $this->info('Respuesta:');

        foreach ($rag->answer($user, $question, $plan) as $piece) {
            $this->output->write($piece); // write (sin salto de línea) = efecto "escribiendo"
        }

        $this->newLine(2);
        $this->comment(sprintf('(%.1f s)', microtime(true) - $start));

        return self::SUCCESS;
    }
}
