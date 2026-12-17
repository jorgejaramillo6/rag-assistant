<?php

namespace App\Models;

use App\Enums\Menu;
use App\Enums\ResourceAccess;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Perfil: define qué menús ve un usuario y a qué recursos (carpetas) accede.
 */
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Recursos con su nivel de acceso en el pivote ("access": read | manage). */
    public function resources(): BelongsToMany
    {
        return $this->belongsToMany(DocumentCollection::class, 'collection_profile', 'profile_id', 'collection_id')
            ->withPivot('access');
    }

    /**
     * Menús que ve este perfil. El perfil administrador ve todos.
     *
     * @return list<Menu>
     */
    public function menus(): array
    {
        if ($this->is_admin) {
            return Menu::cases();
        }

        $keys = DB::table('profile_menu')->where('profile_id', $this->id)->pluck('menu')->all();

        // En el orden del enum (así el menú lateral siempre sale igual)
        return array_values(array_filter(Menu::cases(), fn (Menu $m) => in_array($m->value, $keys, true)));
    }

    /**
     * Reemplaza los menús del perfil.
     *
     * @param  list<Menu>  $menus
     */
    public function syncMenus(array $menus): void
    {
        DB::table('profile_menu')->where('profile_id', $this->id)->delete();
        DB::table('profile_menu')->insert(
            array_map(fn (Menu $m) => ['profile_id' => $this->id, 'menu' => $m->value], $menus),
        );
    }

    /**
     * Reemplaza los recursos del perfil.
     *
     * @param  array<string, ResourceAccess>  $resources  [collection_id => nivel]
     */
    public function syncResources(array $resources): void
    {
        $this->resources()->sync(
            array_map(fn (ResourceAccess $a) => ['access' => $a->value], $resources),
        );
    }
}
