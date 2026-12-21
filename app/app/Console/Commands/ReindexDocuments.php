<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Jobs\ProcessDocument;
use App\Models\Document;
use Illuminate\Console\Command;
use Throwable;

/**
 * Vuelve a extraer, cortar y vectorizar documentos ya subidos.
 * Necesario cada vez que cambia el chunking o el modelo de embeddings:
 * los chunks guardados se hicieron con la versión anterior.
 *
 *   php artisan rag:reindex                 # todos
 *   php artisan rag:reindex --document=ID   # uno
 */
class ReindexDocuments extends Command
{
    protected $signature = 'rag:reindex {--document= : ID de un documento puntual}';

    protected $description = 'Reprocesa los documentos (texto, chunks y embeddings) con el servicio ML actual';

    public function handle(): int
    {
        $documents = Document::query()
            ->when($this->option('document'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('created_at')
            ->get();

        if ($documents->isEmpty()) {
            $this->warn('No hay documentos para reprocesar.');

            return self::FAILURE;
        }

        $failed = 0;

        foreach ($documents as $doc) {
            // El Job ignora documentos ya terminados: lo devolvemos a "pendiente".
            // Mientras se reprocesa no aparece en las búsquedas (solo se busca en "ready").
            $doc->update(['status' => DocumentStatus::Pending, 'error' => null]);

            try {
                // Síncrono: al terminar el comando, todo está reindexado
                // (útil antes de correr rag:eval).
                ProcessDocument::dispatchSync($doc);
                $doc->refresh();
                $this->line(sprintf('  %-55s %s, %d chunks', $doc->original_name, $doc->status->value, $doc->chunks()->count()));
            } catch (Throwable $e) {
                $failed++;
                $this->error("  {$doc->original_name}: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->info(sprintf('Reprocesados: %d · con error: %d', $documents->count() - $failed, $failed));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
