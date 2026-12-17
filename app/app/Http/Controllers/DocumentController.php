<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Services\DocumentAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function __construct(private DocumentAccess $access) {}

    /**
     * GET /documents
     * Lista los documentos de los recursos a los que da acceso el perfil del usuario.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $documents = $this->access->documents($user)
            ->with('collection:id,name')
            ->latest()
            ->get()
            // Elegimos qué datos viajan al frontend: nunca mandamos "path"
            // (ruta interna del servidor) ni el sha256.
            ->map(fn (Document $d) => [
                'id' => $d->id,
                'name' => $d->original_name,
                'collection' => $d->collection->name,
                'size_bytes' => $d->size_bytes,
                'pages' => $d->pages,
                'status' => $d->status->value,     // "pending", "ready"...
                'status_label' => $d->status->label(),   // "En cola", "Listo"...
                'finished' => $d->status->isFinished(),
                'error' => $d->error,
                'created_at' => $d->created_at->toIso8601String(),
                'can_delete' => $this->access->canManage($user, $d->collection),
            ]);

        // Recursos donde este usuario puede SUBIR (nivel "Gestión"; vacío si solo tiene lectura)
        $uploadCollections = $this->access->collections($user)
            ->get(['id', 'name'])
            ->filter(fn (DocumentCollection $c) => $this->access->canManage($user, $c))
            ->map(fn (DocumentCollection $c) => ['id' => $c->id, 'name' => $c->name])
            ->values();

        // Renderiza la página React resources/js/pages/documents/index.tsx
        return Inertia::render('documents/index', [
            'documents' => $documents,
            'uploadCollections' => $uploadCollections,
        ]);
    }

    /**
     * POST /documents
     * Recibe el PDF, lo guarda en una colección y lo deja en la cola para procesar.
     */
    public function store(Request $request): RedirectResponse
    {
        // 1) Validación: PDF real (revisa el contenido, no solo la extensión),
        //    máximo 10 MB (el valor va en kilobytes) y una colección que exista.
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            'collection_id' => ['required', 'string', 'exists:collections,id'],
        ], [
            'collection_id.required' => 'Elige un recurso.',
        ]);

        // 2) Permiso: admin, o editor con acceso a esa colección.
        //    403 = "sé quién eres, pero no puedes hacer esto".
        $collection = DocumentCollection::findOrFail($validated['collection_id']);
        abort_unless($this->access->canManage($request->user(), $collection), 403);

        $file = $validated['file'];

        // 3) Huella digital del archivo: dos PDFs idénticos dan el mismo hash.
        $sha256 = hash_file('sha256', $file->getRealPath());

        // 4) Guardamos el archivo en storage/app/private/documents/
        //    con un nombre aleatorio (nunca confiamos en el nombre del usuario).
        $path = $file->store('documents');

        // 5) Creamos la fila. Si la colección ya tiene este mismo PDF,
        //    la restricción UNIQUE(collection_id, sha256) de la BD lo rechaza.
        //    Lo atrapamos aquí en vez de consultar antes: así es seguro incluso
        //    si llegan dos subidas iguales al mismo tiempo.
        //    DB::transaction: en Postgres, un error deja "rota" la transacción en curso;
        //    con su propia transacción (savepoint) el error se deshace limpio.
        try {
            $document = DB::transaction(fn () => $request->user()->documents()->create([
                'collection_id' => $collection->id,
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
                'sha256' => $sha256,
                'size_bytes' => $file->getSize(),
            ]));
        } catch (UniqueConstraintViolationException) {
            Storage::delete($path); // no dejamos archivos huérfanos

            return back()->withErrors(['file' => "Este documento ya está en «{$collection->name}»."]);
        }

        // 6) A la cola. Responde de inmediato; el worker hace el resto.
        ProcessDocument::dispatch($document);

        return to_route('documents.index');
    }

    /**
     * DELETE /documents/{document}
     * Borra el documento, su archivo y (por cascada en la BD) sus chunks.
     */
    public function destroy(Request $request, Document $document): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user(), $document->collection), 403);

        Storage::delete($document->path);
        $document->delete();

        return to_route('documents.index');
    }
}
