<?php

namespace App\Enums;

/**
 * Menús configurables por perfil. "Inicio" no está aquí: lo ve siempre
 * todo usuario autenticado (es la página a la que llega al entrar).
 *
 * Las rutas también se protegen con el middleware "menu:<clave>":
 * esconder el menú no basta, alguien podría escribir la URL a mano.
 */
enum Menu: string
{
    case Documents = 'documents';
    case Chat = 'chat';
    case AdminUsers = 'admin.users';
    case AdminProfiles = 'admin.profiles';
    case AdminResources = 'admin.resources';

    public function label(): string
    {
        return match ($this) {
            self::Documents => 'Documentos',
            self::Chat => 'Asistente',
            self::AdminUsers => 'Usuarios',
            self::AdminProfiles => 'Perfiles',
            self::AdminResources => 'Recursos',
        };
    }

    /** Sección del menú lateral donde aparece. */
    public function group(): string
    {
        return str_starts_with($this->value, 'admin.') ? 'Administración' : 'Principal';
    }

    public function url(): string
    {
        return match ($this) {
            self::Documents => '/documents',
            self::Chat => '/chat',
            self::AdminUsers => '/admin/users',
            self::AdminProfiles => '/admin/profiles',
            self::AdminResources => '/admin/resources',
        };
    }

    /** Para el frontend: {key, label, group, url}. */
    public function toArray(): array
    {
        return [
            'key' => $this->value,
            'label' => $this->label(),
            'group' => $this->group(),
            'url' => $this->url(),
        ];
    }

    /** Todos los menús, en el orden del enum (así el menú lateral siempre sale igual). */
    public static function options(): array
    {
        return array_map(fn (self $m) => $m->toArray(), self::cases());
    }
}
