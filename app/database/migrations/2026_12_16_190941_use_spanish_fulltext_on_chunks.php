<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cambia la búsqueda por palabras de 'simple' a español con stemming y sin tildes.
 *
 * Antes:  to_tsvector('simple', content)
 *         "Beneficios (gimnasio/cursos)" → 'beneficios', 'gimnasio/cursos'
 * Ahora:  to_tsvector('es_unaccent', replace(content, '/', ' '))
 *         "Beneficios (gimnasio/cursos)" → 'benefici', 'gimnasi', 'curs'
 */
return new class extends Migration
{
    public function up(): void
    {
        // Extensión de Postgres que quita tildes (viene incluida, solo hay que activarla)
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');

        // Configuración propia: copia la de español y agrega "quitar tildes"
        // ANTES de calcular la raíz (spanish_stem).
        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_ts_config WHERE cfgname = 'es_unaccent') THEN
                    CREATE TEXT SEARCH CONFIGURATION es_unaccent (COPY = spanish);
                    ALTER TEXT SEARCH CONFIGURATION es_unaccent
                        ALTER MAPPING FOR hword, hword_part, word WITH unaccent, spanish_stem;
                END IF;
            END
            $$
            SQL);

        // Reemplazamos el índice viejo ('simple') por uno nuevo.
        // OJO: la expresión debe ser IDÉNTICA a la que usa HybridSearch,
        // si no, Postgres no usa el índice.
        DB::statement('DROP INDEX IF EXISTS chunks_content_fulltext');
        DB::statement(<<<'SQL'
            CREATE INDEX chunks_content_es_fulltext ON chunks
            USING gin (to_tsvector('es_unaccent', replace(content, '/', ' ')))
            SQL);
    }

    public function down(): void
    {
        // Volver atrás: índice 'simple' original
        DB::statement('DROP INDEX IF EXISTS chunks_content_es_fulltext');
        DB::statement("CREATE INDEX chunks_content_fulltext ON chunks USING gin (to_tsvector('simple', content))");
        DB::statement('DROP TEXT SEARCH CONFIGURATION IF EXISTS es_unaccent');
    }
};