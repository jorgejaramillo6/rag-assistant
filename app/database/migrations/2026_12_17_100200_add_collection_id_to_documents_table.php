<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Cada documento pasa a pertenecer a una colección.
 * user_id se mantiene, pero ahora significa "quién lo subió".
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Columna nullable para poder rellenar las filas existentes.
        //    restrictOnDelete: no se puede borrar una colección que tiene documentos.
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignUlid('collection_id')->nullable()->after('id')
                ->constrained()->restrictOnDelete();
        });

        // 2) Los documentos que ya existían van a una colección "General".
        if (DB::table('documents')->exists()) {
            $generalId = Str::lower((string) Str::ulid());

            DB::table('collections')->insert([
                'id' => $generalId,
                'name' => 'General',
                'description' => 'Documentos subidos antes de existir las colecciones',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('documents')->update(['collection_id' => $generalId]);
        }

        // 3) Ahora sí, obligatoria.
        DB::statement('ALTER TABLE documents ALTER COLUMN collection_id SET NOT NULL');

        // 4) Duplicados: antes "un usuario no sube dos veces el mismo PDF";
        //    ahora "una colección no tiene dos veces el mismo PDF"
        //    (el mismo archivo sí puede estar en dos colecciones distintas).
        Schema::table('documents', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'sha256']);
            $table->unique(['collection_id', 'sha256']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropUnique(['collection_id', 'sha256']);
            $table->unique(['user_id', 'sha256']);
            $table->dropConstrainedForeignId('collection_id');
        });
    }
};
