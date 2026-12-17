<?php

namespace App\Enums;

/**
 * Nivel de acceso de un perfil sobre un recurso (carpeta).
 */
enum ResourceAccess: string
{
    case Read = 'read';     // ver documentos y preguntarle al asistente
    case Manage = 'manage'; // además, subir y borrar documentos

    public function label(): string
    {
        return match ($this) {
            self::Read => 'Lectura',
            self::Manage => 'Gestión',
        };
    }
}
