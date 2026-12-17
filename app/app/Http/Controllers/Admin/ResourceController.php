<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DocumentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mantenedor de recursos: las carpetas de la empresa (RRHH, Operaciones…).
 * Qué perfiles acceden a cada recurso se configura desde Perfiles.
 */
class ResourceController extends Controller
{
    public function index(): Response
    {
        $resources = DocumentCollection::query()
            ->withCount('documents')
            ->with('profiles:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (DocumentCollection $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'documents_count' => $c->documents_count,
                'profiles' => $c->profiles
                    ->sortBy('name')
                    ->map(fn ($p) => ['name' => $p->name, 'access' => $p->pivot->access])
                    ->values(),
            ]);

        return Inertia::render('admin/resources/index', [
            'resources' => $resources,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        DocumentCollection::create($data);

        return back()->with('success', "Recurso {$data['name']} creado.");
    }

    public function update(Request $request, DocumentCollection $resource): RedirectResponse
    {
        $resource->update($this->validated($request, $resource));

        return back()->with('success', "Recurso {$resource->name} actualizado.");
    }

    public function destroy(DocumentCollection $resource): RedirectResponse
    {
        // La BD también lo impide (restrictOnDelete); aquí damos un mensaje claro.
        if ($resource->documents()->exists()) {
            return back()->withErrors(['general' => "El recurso {$resource->name} tiene documentos: bórralos o muévelos primero."]);
        }

        $resource->delete();

        return back()->with('success', "Recurso {$resource->name} eliminado.");
    }

    private function validated(Request $request, ?DocumentCollection $resource = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('collections')->ignore($resource?->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
