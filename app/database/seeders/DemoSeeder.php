<?php

namespace Database\Seeders;

use App\Enums\Menu;
use App\Enums\ResourceAccess;
use App\Models\DocumentCollection;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Datos de demostración (todo ficticio): recursos de una empresa, perfiles
 * típicos y un usuario por perfil. Es idempotente: correrlo dos veces no duplica.
 *
 *   docker compose exec app php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    /** Contraseña de las cuentas demo: SOLO para entornos locales. */
    private const DEMO_PASSWORD = 'demo-portal-2026';

    public function run(): void
    {
        // ─── Recursos (carpetas de la empresa) ───────────────────────────
        $resources = collect([
            'Recursos Humanos' => 'Contratos, reglamento interno, beneficios y vacaciones.',
            'Operaciones' => 'Procedimientos, turnos y manuales de faena.',
            'Seguridad y Salud' => 'Protocolos de prevención de riesgos y emergencias.',
            'Finanzas' => 'Políticas de gastos, rendiciones y presupuestos.',
            'General' => 'Documentos para toda la empresa.',
        ])->map(fn (string $description, string $name) => DocumentCollection::firstOrCreate(
            ['name' => $name],
            ['description' => $description],
        ));

        // ─── Perfiles ────────────────────────────────────────────────────
        $admin = Profile::firstOrCreate(['name' => 'Administrador'], ['description' => 'Acceso total a la plataforma.']);
        $admin->forceFill(['is_admin' => true])->save();

        $rrhh = $this->profile(
            'Analista RRHH',
            'Gestiona la documentación de personas.',
            [Menu::Documents, Menu::Chat],
            [
                $resources['Recursos Humanos']->id => ResourceAccess::Manage,
                $resources['General']->id => ResourceAccess::Read,
            ],
        );

        $operaciones = $this->profile(
            'Supervisor Operaciones',
            'Gestiona procedimientos y consulta seguridad.',
            [Menu::Documents, Menu::Chat],
            [
                $resources['Operaciones']->id => ResourceAccess::Manage,
                $resources['Seguridad y Salud']->id => ResourceAccess::Read,
                $resources['General']->id => ResourceAccess::Read,
            ],
        );

        $colaborador = $this->profile(
            'Colaborador',
            'Consulta documentos generales con el asistente.',
            [Menu::Chat],
            [$resources['General']->id => ResourceAccess::Read],
        );

        $auditor = $this->profile(
            'Auditor',
            'Revisa usuarios y permisos; sin acceso a documentos.',
            [Menu::AdminUsers, Menu::AdminProfiles],
            [],
        );

        // ─── Usuarios demo (correos en un dominio ficticio .test) ─────────
        $this->user('Ana Torres', 'admin@portal.test', $admin);
        $this->user('Bruno Díaz', 'rrhh@portal.test', $rrhh);
        $this->user('Carla Muñoz', 'operaciones@portal.test', $operaciones);
        $this->user('Diego Rojas', 'colaborador@portal.test', $colaborador);
        $this->user('Elena Vidal', 'auditor@portal.test', $auditor);
    }

    /** Crea o actualiza un perfil y sincroniza sus menús y recursos. */
    private function profile(string $name, string $description, array $menus, array $resources): Profile
    {
        $profile = Profile::updateOrCreate(['name' => $name], ['description' => $description]);
        $profile->syncMenus($menus);
        $profile->syncResources($resources);

        return $profile;
    }

    private function user(string $name, string $email, Profile $profile): void
    {
        $user = User::firstOrNew(['email' => $email]);
        $user->name = $name;
        $user->profile_id = $profile->id;

        // La contraseña solo se fija al crear: si alguien la cambió, no se pisa
        if (! $user->exists) {
            $user->password = self::DEMO_PASSWORD;
            $user->email_verified_at = now();
        }

        $user->save();
    }
}
