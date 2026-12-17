<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Menu;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Documentos que subió este usuario. */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** Conversaciones del chat (privadas de cada usuario). */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * Perfil del usuario (menús + recursos). "profile_id" NO está en $fillable
     * a propósito: nadie puede darse un perfil mandándolo en un formulario
     * (asignación masiva); solo un administrador lo asigna explícitamente.
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->profile?->is_admin;
    }

    /**
     * Menús que puede ver (sin perfil: ninguno).
     *
     * @return list<Menu>
     */
    public function menus(): array
    {
        return $this->profile?->menus() ?? [];
    }

    public function canSeeMenu(Menu $menu): bool
    {
        return in_array($menu, $this->menus(), true);
    }
}
