<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chunks', function (Blueprint $table) {
            $table->id();

            // foreignUlid (no foreignId): el id de documents es ULID (char 26), no número
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();

            $table->unsignedInteger('page');
            $table->unsignedInteger('chunk_index');
            $table->text('content');

            // 384 = tamaño exacto de los vectores que genera nuestro modelo de embeddings
            $table->vector('embedding', 384);

            // Un documento no puede tener dos chunks con el mismo número
            $table->unique(['document_id', 'chunk_index']);

            // Índice GIN para búsqueda por palabras ('simple' = sin reglas de idioma)
            $table->fullText('content')->language('simple');
        });

        // Laravel no sabe crear índices HNSW: SQL puro
        DB::statement('CREATE INDEX chunks_embedding_hnsw ON chunks USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
    }
};