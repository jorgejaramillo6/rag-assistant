<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Activa la extensión pgvector (tipo "vector" e índices HNSW).
 *
 * Al principio la activamos a mano en la base de desarrollo. Esta migración
 * lleva una fecha anterior a la de chunks para que una base NUEVA
 * (la de tests, o alguien que clona el repo) quede lista con `migrate`.
 * En una base que ya la tiene, IF NOT EXISTS hace que no pase nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
    }

    public function down(): void
    {
        // No la borramos: otras tablas dependen de ella.
    }
};
