<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Models\DocumentCollection;
use App\Models\Profile;
use App\Models\User;
use App\Services\DocumentAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inicio: resumen de lo que el usuario puede ver según su perfil.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DocumentAccess $access): Response
    {
        $user = $request->user();

        $documents = $access->documents($user);

        // Recursos con cuántos documentos listos tiene cada uno (solo los permitidos)
        $resources = $access->collections($user)
            ->withCount(['documents as ready_count' => fn ($q) => $q->where('status', DocumentStatus::Ready)])
            ->get()
            ->map(fn (DocumentCollection $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'documents' => $c->ready_count,
            ]);

        return Inertia::render('dashboard', [
            'stats' => [
                'documents' => (clone $documents)->where('status', DocumentStatus::Ready)->count(),
                'pages' => (int) (clone $documents)->where('status', DocumentStatus::Ready)->sum('pages'),
                'resources' => $resources->count(),
                'processing' => (clone $documents)->whereIn('status', [DocumentStatus::Pending, DocumentStatus::Processing])->count(),
            ],
            'resources' => $resources,
            // Solo para administradores: tamaño de la organización
            'admin' => $user->isAdmin() ? [
                'users' => User::count(),
                'profiles' => Profile::count(),
                'without_profile' => User::whereNull('profile_id')->count(),
            ] : null,
        ]);
    }
}
