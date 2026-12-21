<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perfiles: definen qué MENÚS ve un usuario (y, en otra tabla, a qué RECURSOS accede).
 * Cada usuario tiene un perfil.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            // Perfil de administración total: ve todos los menús y todos los recursos,
            // incluso los que se creen en el futuro. No se puede borrar.
            $table->boolean('is_admin')->default(false);
            $table->timestamps();
        });

        // Menús que ve cada perfil (claves de App\Enums\Menu)
        Schema::create('profile_menu', function (Blueprint $table) {
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->string('menu');
            $table->primary(['profile_id', 'menu']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Sin perfil = no ve nada hasta que un administrador le asigne uno.
            // restrictOnDelete: no se puede borrar un perfil que tiene usuarios.
            $table->foreignId('profile_id')->nullable()->after('email')
                ->constrained()->restrictOnDelete();
        });

        // Perfil base de administración. Los usuarios que ya existían lo veían todo:
        // pasan a este perfil para que nadie pierda acceso con el cambio.
        $adminId = DB::table('profiles')->insertGetId([
            'name' => 'Administrador',
            'description' => 'Acceso total a la plataforma',
            'is_admin' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->update(['profile_id' => $adminId]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('profile_id');
        });
        Schema::dropIfExists('profile_menu');
        Schema::dropIfExists('profiles');
    }
};
