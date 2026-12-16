<?php

namespace App\Jobs;

use App\Enums\DocumentStatus;
use App\Models\Chunk;
use App\Models\Document;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Pgvector\Laravel\Vector;
use RuntimeException;
use Throwable;

/**
 * Procesa un PDF subido:
 *   1. Lo envía al servicio ML (/process)
 *   2. Recibe páginas + chunks con su embedding
 *   3. Guarda todos los chunks en una transacción
 *   4. Marca el documento como "ready" (o "failed" con el motivo)
 */
class ProcessDocument implements ShouldQueue
{
    use Queueable;

    /** Máximo de intentos si algo falla de forma temporal (ej: ML caído). */
    public int $tries = 3;

    /** Segundos de espera antes del 2º y 3º intento. */
    public array $backoff = [10, 60];

    /** Tiempo máximo que puede durar un intento. */
    public int $timeout = 180;

    /**
     * Al encolar solo se guarda el ID del documento (no el objeto completo).
     * Cuando el worker toma el Job, Laravel lo vuelve a buscar en la BD.
     */
    public function __construct(public Document $document) {}

    public function handle(): void
    {
        $doc = $this->document;

        // Si ya terminó (ej: el Job se encoló dos veces), no hacemos nada.
        if ($doc->status->isFinished()) {
            return;
        }

        $doc->update(['status' => DocumentStatus::Processing, 'error' => null]);

        // Enviamos el PDF como multipart/form-data, igual que en /docs con "Try it out".
        $response = Http::timeout(150)
            ->attach('file', Storage::get($doc->path), $doc->original_name)
            ->post(config('services.ml.url') . '/process');

        // 422 = el PDF es inválido o no tiene texto. Reintentar no lo arregla:
        // marcamos el Job como fallido de inmediato (esto llama a failed()).
        if ($response->status() === 422) {
            $this->fail(new RuntimeException(
                $response->json('detail') ?? 'El PDF no se pudo procesar.'
            ));
            return;
        }

        // Cualquier otro error (500, timeout...) lanza una excepción
        // y Laravel reintenta según $tries / $backoff.
        $response->throw();

        $data = $response->json();

        // Todo o nada: o se guardan TODOS los chunks y queda "ready",
        // o no se guarda nada (no queremos un documento a medio indexar).
        DB::transaction(function () use ($doc, $data) {
            // Si es un reintento, borramos chunks de un intento anterior.
            $doc->chunks()->delete();

            $rows = array_map(fn (array $c) => [
                'document_id' => $doc->id,
                'page'        => $c['page'],
                'chunk_index' => $c['chunk_index'],
                'content'     => $c['content'],
                // pgvector espera el texto "[0.12,-0.03,...]"; Vector lo formatea.
                'embedding'   => (string) new Vector($c['embedding']),
            ], $data['chunks']);

            // Insert masivo en lotes de 100: 1 query por lote en vez de 1 por chunk.
            foreach (array_chunk($rows, 100) as $batch) {
                Chunk::insert($batch);
            }

            $doc->update([
                'status' => DocumentStatus::Ready,
                'pages'  => $data['pages'],
            ]);
        });
    }

    /**
     * Se ejecuta cuando el Job se rinde: 422 o agotó los 3 intentos.
     * Guardamos el motivo para mostrárselo al usuario.
     */
    public function failed(?Throwable $e): void
    {
        $this->document->update([
            'status' => DocumentStatus::Failed,
            'error'  => Str::limit($e?->getMessage() ?? 'Error desconocido', 1000),
        ]);
    }
}