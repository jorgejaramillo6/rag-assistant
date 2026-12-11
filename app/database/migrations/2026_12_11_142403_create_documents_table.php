<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            // ID tipo ULID (26 caracteres): no adivinable y ordenable por fecha
            $table->ulid('id')->primary();

            // Dueño del documento; si se borra el usuario, se borran sus documentos
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Nombre con que el usuario subió el archivo (ej: "contrato.pdf")
            $table->string('original_name');

            // Ruta donde lo guardamos en el disco del servidor
            $table->string('path');

            // Huella digital del archivo: siempre 64 caracteres hexadecimales
            $table->char('sha256', 64);

            // Tamaño en bytes (puede ser grande, nunca negativo)
            $table->unsignedBigInteger('size_bytes');

            // Cantidad de páginas: no se sabe hasta procesar el PDF
            $table->unsignedInteger('pages')->nullable();

            // Estado del procesamiento; indexado porque filtraremos por él
            $table->string('status')->default('pending')->index();

            // Motivo del fallo, solo si status = 'failed'
            $table->text('error')->nullable();

            // created_at y updated_at
            $table->timestamps();

            // Un usuario no puede subir el mismo archivo dos veces
            $table->unique(['user_id', 'sha256']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};