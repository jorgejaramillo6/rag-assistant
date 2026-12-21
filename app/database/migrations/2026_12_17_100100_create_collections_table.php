<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos = carpetas de la empresa (Recursos Humanos, Operaciones…).
 * En el código se llaman "collections" (modelo DocumentCollection).
 * Cada perfil accede a algunos recursos, con nivel de lectura o gestión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // Permisos: una fila = "este perfil accede a este recurso con este nivel".
        // Los perfiles is_admin no necesitan filas aquí: acceden a todo.
        Schema::create('collection_profile', function (Blueprint $table) {
            $table->foreignUlid('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->string('access')->default('read'); // App\Enums\ResourceAccess
            $table->primary(['collection_id', 'profile_id']);
            // Para la consulta frecuente "¿a qué recursos accede este perfil?"
            $table->index('profile_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_profile');
        Schema::dropIfExists('collections');
    }
};
