<?php

namespace App\Http\Middleware;

use App\Enums\Menu;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege una ruta según los menús del perfil: Route::...->middleware('menu:documents').
 *
 * Esconder un menú en el frontend NO es seguridad: cualquiera puede escribir
 * la URL a mano. Por eso el backend revisa lo mismo en cada petición.
 */
class EnsureMenuAccess
{
    public function handle(Request $request, Closure $next, string $menu): Response
    {
        abort_unless($request->user()?->canSeeMenu(Menu::from($menu)), 403);

        return $next($request);
    }
}
