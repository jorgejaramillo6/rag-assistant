<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mantenedor de usuarios: crear, editar, asignar perfil y ver qué menús
 * y recursos resultan de ese perfil.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->with('profile.resources:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'profile' => $u->profile ? ['id' => $u->profile->id, 'name' => $u->profile->name, 'is_admin' => $u->profile->is_admin] : null,
                // Lo que "resulta" del perfil: así el admin ve de un vistazo qué puede hacer cada uno
                'menus' => array_map(fn ($m) => $m->label(), $u->menus()),
                'resources' => $this->resourcesOf($u->profile),
                'is_self' => $u->id === $request->user()->id,
                'created_at' => $u->created_at->toIso8601String(),
            ]);

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'profiles' => Profile::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
            'profile_id' => ['nullable', 'integer', 'exists:profiles,id'],
        ]);

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'], // el cast "hashed" la encripta
        ]);
        // Asignación explícita (no masiva): solo un admin llega a este controlador
        $user->profile_id = $data['profile_id'] ?? null;
        $user->email_verified_at = now(); // lo creó un administrador: correo confiable
        $user->save();

        return back()->with('success', "Usuario {$user->name} creado.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => ['nullable', Password::defaults()], // vacío = no cambiar
            'profile_id' => ['nullable', 'integer', 'exists:profiles,id'],
        ]);

        // Protección: un admin no puede quitarse a sí mismo el perfil de administrador
        // (se quedaría sin acceso a este mantenedor y nadie podría arreglarlo).
        $newProfile = isset($data['profile_id']) ? Profile::find($data['profile_id']) : null;
        if ($user->is($request->user()) && ! $newProfile?->is_admin) {
            return back()->withErrors(['profile_id' => 'No puedes quitarte tu propio perfil de administrador.']);
        }

        $user->fill(['name' => $data['name'], 'email' => $data['email']]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->profile_id = $data['profile_id'] ?? null;
        $user->save();

        return back()->with('success', "Usuario {$user->name} actualizado.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->withErrors(['general' => 'No puedes eliminar tu propio usuario.']);
        }

        $user->delete();

        return back()->with('success', "Usuario {$user->name} eliminado.");
    }

    /** Recursos y nivel de acceso que da un perfil (admin: todos con gestión). */
    private function resourcesOf(?Profile $profile): array
    {
        if (! $profile) {
            return [];
        }

        if ($profile->is_admin) {
            return [['name' => 'Todos los recursos', 'access' => 'manage']];
        }

        return $profile->resources
            ->sortBy('name')
            ->map(fn ($r) => ['name' => $r->name, 'access' => $r->pivot->access])
            ->values()
            ->all();
    }
}
