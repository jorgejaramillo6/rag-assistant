<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Menu;
use App\Enums\ResourceAccess;
use App\Http\Controllers\Controller;
use App\Models\DocumentCollection;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mantenedor de perfiles: qué menús ve y a qué recursos accede (lectura o gestión).
 */
class ProfileController extends Controller
{
    public function index(): Response
    {
        $profiles = Profile::query()
            ->withCount('users')
            ->with('resources:id,name')
            ->orderByDesc('is_admin')
            ->orderBy('name')
            ->get()
            ->map(fn (Profile $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'description' => $p->description,
                'is_admin' => $p->is_admin,
                'users_count' => $p->users_count,
                'menus' => array_map(fn (Menu $m) => $m->value, $p->menus()),
                'resources' => $p->resources
                    ->map(fn ($r) => ['id' => $r->id, 'access' => $r->pivot->access])
                    ->values(),
            ]);

        return Inertia::render('admin/profiles/index', [
            'profiles' => $profiles,
            'menuOptions' => Menu::options(),
            'resourceOptions' => DocumentCollection::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            $profile = Profile::create(['name' => $data['name'], 'description' => $data['description'] ?? null]);
            $this->syncPermissions($profile, $data);
        });

        return back()->with('success', "Perfil {$data['name']} creado.");
    }

    public function update(Request $request, Profile $profile): RedirectResponse
    {
        $data = $this->validated($request, $profile);

        DB::transaction(function () use ($profile, $data) {
            $profile->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);

            // El perfil administrador siempre ve todo: sus menús y recursos no se editan
            if (! $profile->is_admin) {
                $this->syncPermissions($profile, $data);
            }
        });

        return back()->with('success', "Perfil {$profile->name} actualizado.");
    }

    public function destroy(Profile $profile): RedirectResponse
    {
        if ($profile->is_admin) {
            return back()->withErrors(['general' => 'El perfil Administrador no se puede eliminar.']);
        }

        if ($profile->users()->exists()) {
            return back()->withErrors(['general' => "El perfil {$profile->name} tiene usuarios asignados: cámbialos de perfil primero."]);
        }

        $profile->delete();

        return back()->with('success', "Perfil {$profile->name} eliminado.");
    }

    private function validated(Request $request, ?Profile $profile = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('profiles')->ignore($profile?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'menus' => ['array'],
            'menus.*' => [Rule::enum(Menu::class)],
            'resources' => ['array'],
            'resources.*.id' => ['required', 'string', 'exists:collections,id'],
            'resources.*.access' => ['required', Rule::enum(ResourceAccess::class)],
        ]);
    }

    private function syncPermissions(Profile $profile, array $data): void
    {
        $profile->syncMenus(array_map(fn (string $m) => Menu::from($m), $data['menus'] ?? []));

        $resources = [];
        foreach ($data['resources'] ?? [] as $r) {
            $resources[$r['id']] = ResourceAccess::from($r['access']);
        }
        $profile->syncResources($resources);
    }
}
