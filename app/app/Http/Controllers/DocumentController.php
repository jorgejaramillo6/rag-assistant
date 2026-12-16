<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    /**
     * GET /documents
     * Lista los documentos del usuario logueado (los más nuevos primero).
     */
    public function index(Request $request): Response
    {
        $documents = $request->user()
            ->documents()
            ->latest()
            ->get()
            // Elegimos qué datos viajan al frontend: nunca mandamos "path"
            // (ruta interna del servidor) ni el sha256.
            ->map(fn (Document $d) => [
                'id'           => $d->id,
                'name'         => $d->original_name,
                'size_bytes'   => $d->size_bytes,
                'pages'        => $d->pages,
                'status'       => $d->status->value,     // "pending", "ready"...
                'status_label' => $d->status->label(),   // "En cola", "Listo"...
                'finished'     => $d->status->isFinished(),
                'error'        => $d->error,
                'created_at'   => $d->created_at->toIso8601String(),
            ]);

        // Renderiza la página React resources/js/pages/documents/index.tsx
        return Inertia::render('documents/index', [
            'documents' => $documents,
        ]);
    }

    /**
     * POST /documents
     * Recibe el PDF, lo guarda y lo deja en la cola para procesar.
     */
    public function store(Request $request): RedirectResponse
    {
        // 1) Validación: obligatorio, PDF real (revisa el contenido, no solo
        //    la extensión) y máximo 10 MB (el valor va en kilobytes).
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $file = $validated['file'];

        // 2) Huella digital del archivo: dos PDFs idénticos dan el mismo hash.
        $sha256 = hash_file('sha256', $file->getRealPath());

        // 3) Guardamos el archivo en storage/app/private/documents/
        //    con un nombre aleatorio (nunca confiamos en el nombre del usuario).
        $path = $file->store('documents');

        // 4) Creamos la fila. Si el usuario ya subió este mismo PDF,
        //    la restricción UNIQUE(user_id, sha256) de la BD lo rechaza.
        //    Lo atrapamos aquí en vez de consultar antes: así es seguro incluso
        //    si llegan dos subidas iguales al mismo tiempo.
        try {
            $document = $request->user()->documents()->create([
                'original_name' => $file->getClientOriginalName(),
                'path'          => $path,
                'sha256'        => $sha256,
                'size_bytes'    => $file->getSize(),
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::delete($path); // no dejamos archivos huérfanos
            return back()->withErrors(['file' => 'Ya subiste este documento.']);
        }

        // 5) A la cola. Responde de inmediato; el worker hace el resto.
        ProcessDocument::dispatch($document);

        return to_route('documents.index');
    }
}