<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\ResourceAccess;
use App\Models\Document;
use App\Models\DocumentCollection;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * LA regla de acceso del sistema, en un solo lugar (ver docs/DESIGN.md):
 *
 *   Usuario → Perfil → Recursos (carpetas) con nivel "Lectura" o "Gestión".
 *   El perfil administrador accede a todos los recursos con "Gestión".
 *
 *   documentos buscables =
 *         documentos en recursos del perfil del usuario (admin: todos)
 *       ∩ recursos elegidos en el chat (si eligió)
 *       ∩ documento elegido en el chat (si eligió)
 *       ∩ estado = ready
 *
 * Todo lo que muestra o busca documentos pasa por aquí. Si mañana cambia
 * la regla, se cambia solo esta clase (y sus tests).
 */
class DocumentAccess
{
    /**
     * Recursos que el usuario puede usar (admin: todos), ordenados por nombre.
     *
     * @return Builder<DocumentCollection>
     */
    public function collections(User $user): Builder
    {
        $query = DocumentCollection::query()->orderBy('name');

        if ($user->isAdmin()) {
            return $query;
        }

        return $query->whereIn('id', $this->grantedCollectionIds($user));
    }

    /** ¿Puede ver los documentos de este recurso y preguntarle al asistente? */
    public function canUse(User $user, DocumentCollection $collection): bool
    {
        return $this->collections($user)->whereKey($collection->id)->exists();
    }

    /** ¿Puede subir y borrar documentos en este recurso? (admin, o nivel "Gestión") */
    public function canManage(User $user, DocumentCollection $collection): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->grantedCollectionIds($user, ResourceAccess::Manage)
            ->where('collection_id', $collection->id)
            ->exists();
    }

    /**
     * Documentos que el usuario puede VER (cualquier estado), para listados.
     *
     * @return Builder<Document>
     */
    public function documents(User $user): Builder
    {
        $query = Document::query();

        if ($user->isAdmin()) {
            return $query;
        }

        return $query->whereIn('collection_id', $this->grantedCollectionIds($user));
    }

    /**
     * IDs de los documentos en los que se puede BUSCAR ahora.
     * Lista vacía = no hay nada que buscar (la búsqueda devuelve cero resultados).
     *
     * @return list<string>
     */
    public function searchableDocumentIds(User $user, ?SearchScope $scope = null): array
    {
        $query = $this->documents($user)->where('status', DocumentStatus::Ready);

        // El alcance del chat solo puede ACHICAR lo permitido (se suma con AND).
        if ($scope?->collectionIds !== null) {
            $query->whereIn('collection_id', $scope->collectionIds);
        }

        if ($scope?->documentId !== null) {
            $query->whereKey($scope->documentId);
        }

        return $query->pluck('id')->all();
    }

    /**
     * Subconsulta: recursos asignados al perfil del usuario (tabla collection_profile).
     * Sin perfil = ningún recurso.
     */
    private function grantedCollectionIds(User $user, ?ResourceAccess $minimum = null): QueryBuilder
    {
        $query = DB::table('collection_profile')
            ->select('collection_id')
            // profile_id null → "where profile_id is null" no calza con ninguna fila
            ->where('profile_id', $user->profile_id);

        if ($minimum === ResourceAccess::Manage) {
            $query->where('access', ResourceAccess::Manage->value);
        }

        return $query;
    }
}
