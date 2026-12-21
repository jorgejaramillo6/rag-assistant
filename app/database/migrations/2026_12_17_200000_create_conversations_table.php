<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una conversación del chat. Es privada: solo la ve quien la creó.
        Schema::create('conversations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120); // la primera pregunta, recortada
            $table->timestamps();

            $table->index(['user_id', 'updated_at']); // "mis conversaciones recientes"
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);                 // user | assistant
            $table->text('content');
            $table->json('sources')->nullable();        // fuentes que se le mostraron (assistant)
            $table->string('search_query')->nullable(); // con qué palabras buscó (assistant)
            $table->float('seconds')->nullable();       // cuánto tardó (assistant)
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
