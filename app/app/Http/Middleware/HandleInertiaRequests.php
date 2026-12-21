<?php

namespace App\Http\Middleware;

use App\Enums\Menu;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                // Para el menú lateral y la cabecera. Solo lo que el perfil permite.
                'profile' => $user?->profile?->name,
                'menus' => $user ? array_map(fn (Menu $m) => $m->toArray(), $user->menus()) : [],
            ],
            // Mensajes de los mantenedores ("Usuario creado", etc.)
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
            ],
        ]);
    }
}
