<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pgvector\Laravel\Vector;

/**
 * Búsqueda híbrida: semántica (pgvector) + palabras (full-text de Postgres),
 * combinadas con Reciprocal Rank Fusion (RRF) en UNA sola consulta SQL.
 */
class HybridSearch
{
    /** Constante estándar de RRF: suaviza la diferencia entre posiciones. */
    private const RRF_K = 60;

    /** Cuántos candidatos trae cada búsqueda antes de combinar. */
    private const CANDIDATES = 20;

    /**
     * Palabras vacías en español. Aparecen en casi todos los textos,
     * así que no ayudan a encontrar nada y solo meten ruido.
     */
    private const STOPWORDS = [
        'a', 'al', 'ante', 'con', 'como', 'cómo', 'cual', 'cuál', 'cuales', 'cuáles',
        'cuando', 'cuándo', 'cuanto', 'cuánto', 'cuanta', 'cuánta', 'cuantos', 'cuántos',
        'de', 'del', 'donde', 'dónde', 'el', 'él', 'ella', 'en', 'entre', 'era', 'es',
        'esa', 'ese', 'eso', 'esta', 'está', 'estas', 'este', 'esto', 'estos', 'están',
        'fue', 'ha', 'han', 'hay', 'la', 'las', 'le', 'les', 'lo', 'los', 'me', 'mi',
        'mis', 'muy', 'más', 'mas', 'nos', 'o', 'para', 'pero', 'por', 'que', 'qué',
        'se', 'ser', 'si', 'sí', 'sin', 'sobre', 'son', 'su', 'sus', 'te', 'tu', 'tus',
        'un', 'una', 'unas', 'uno', 'unos', 'va', 'van', 'voy', 'y', 'ya', 'yo',
    ];

    // Laravel "inyecta" las dependencias automáticamente (service container).
    public function __construct(
        private EmbeddingClient $embeddings,
        private DocumentAccess $access, // CAMBIO: la regla de acceso decide dónde se busca
    ) {}

    /**
     * @return Collection<int, SearchHit>
     */
    public function search(User $user, string $query, int $limit = 5, ?SearchScope $scope = null): Collection
    {
        // 0) ¿En qué documentos puede buscar este usuario? (permisos + alcance del chat + ready)
        $documentIds = $this->access->searchableDocumentIds($user, $scope);

        // Nada permitido = nada que buscar. Ni siquiera llamamos al servicio de embeddings.
        if ($documentIds === []) {
            return collect();
        }

        // 1) Pregunta → vector, con el mismo modelo que los chunks.
        $vector = (string) new Vector($this->embeddings->embed($query));

        // 2) Una sola consulta. Los "?" se reemplazan EN ORDEN por estos valores
        //    (consulta preparada: nunca concatenamos texto del usuario en el SQL).
        $rows = DB::select(self::SQL, [
            $vector,                        // params.embedding
            $this->keywordQuery($query),    // params.tsquery ya filtrado
            self::RRF_K,                    // params.rrf_k
            $this->toPgArray($documentIds), // allowed: documentos permitidos por DocumentAccess
            self::CANDIDATES,               // LIMIT semántica
            self::CANDIDATES,               // LIMIT palabras
            $limit,                         // LIMIT final
        ]);

        return collect($rows)->map(fn (object $r) => new SearchHit(
            chunkId: (int) $r->id,
            documentId: $r->document_id,
            documentName: $r->document_name,
            page: (int) $r->page,
            content: $r->content,
            score: (float) $r->score,
            semanticRank: $r->semantic_rank !== null ? (int) $r->semantic_rank : null,
            keywordRank: $r->keyword_rank !== null ? (int) $r->keyword_rank : null,
        ));
    }

    /**
     * Lista de IDs → literal de arreglo de Postgres: ['a','b'] → '{a,b}'.
     * Los ULID solo tienen letras y números, así que no hay nada que escapar;
     * igual lo validamos para que un ID raro nunca llegue al SQL.
     *
     * @param  list<string>  $ids
     */
    private function toPgArray(array $ids): string
    {
        foreach ($ids as $id) {
            if (! preg_match('/^[0-9a-z]{26}$/i', $id)) {
                throw new \InvalidArgumentException("ID de documento inválido: {$id}");
            }
        }

        return '{'.implode(',', $ids).'}';
    }

    /**
     * Arma la consulta de palabras para Postgres.
     * "¿Cuánto me van a pagar?" → "pagar"
     * "¿Qué pasa si renuncio antes?" → "pasa | renuncio | antes"
     * (Postgres después reduce cada término a su raíz: renuncio → renunci)
     */
    private function keywordQuery(string $query): string
    {
        // Solo letras (\p{L} incluye tildes y ñ): descarta ¿?¡!,.() y números sueltos.
        // Así además es imposible "inyectar" operadores de tsquery (&, |, !, :).
        preg_match_all('/\p{L}+/u', mb_strtolower($query), $matches);

        $terms = array_filter(
            array_unique($matches[0]),
            fn (string $w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOPWORDS, true),
        );

        // "|" = OR: basta con que el chunk contenga uno de los términos.
        return implode(' | ', $terms);
    }

    private const SQL = <<<'SQL'
        -- Parámetros calculados una sola vez
        WITH params AS (
            SELECT
                ?::vector AS embedding,
                -- CAMBIO: 'es_unaccent' = español con raíces y sin tildes
                to_tsquery('es_unaccent', ?) AS tsquery,
                ?::int AS rrf_k
        ),

        -- Seguridad: solo los documentos que permite DocumentAccess
        -- (permisos por colección + alcance del chat + estado ready)
        allowed AS (
            SELECT unnest(?::char(26)[]) AS id
        ),

        -- Búsqueda semántica: <=> es distancia coseno (usa el índice HNSW)
        semantic AS (
            SELECT id, ROW_NUMBER() OVER (ORDER BY distance) AS rank
            FROM (
                SELECT c.id, c.embedding <=> (SELECT embedding FROM params) AS distance
                FROM chunks c
                WHERE c.document_id IN (SELECT id FROM allowed)
                ORDER BY distance
                LIMIT ?
            ) t
        ),

        -- Búsqueda por palabras: @@ = "el texto calza con la consulta" (usa el índice GIN)
        -- CAMBIO: misma expresión EXACTA que el índice de la migración
        keyword AS (
            SELECT id, ROW_NUMBER() OVER (ORDER BY score DESC) AS rank
            FROM (
                SELECT c.id, ts_rank_cd(to_tsvector('es_unaccent', replace(c.content, '/', ' ')), p.tsquery) AS score
                FROM chunks c, params p
                WHERE c.document_id IN (SELECT id FROM allowed)
                  AND to_tsvector('es_unaccent', replace(c.content, '/', ' ')) @@ p.tsquery
                ORDER BY score DESC
                LIMIT ?
            ) t
        ),

        -- RRF: FULL OUTER JOIN conserva chunks que aparecen en una sola lista
        fused AS (
            SELECT
                COALESCE(s.id, k.id) AS id,
                s.rank AS semantic_rank,
                k.rank AS keyword_rank,
                COALESCE(1.0 / ((SELECT rrf_k FROM params) + s.rank), 0)
              + COALESCE(1.0 / ((SELECT rrf_k FROM params) + k.rank), 0) AS score
            FROM semantic s
            FULL OUTER JOIN keyword k ON k.id = s.id
        )

        -- Resultado final con el texto y el nombre del documento (para citar)
        SELECT f.id, f.score, f.semantic_rank, f.keyword_rank,
               c.page, c.content,
               d.id AS document_id, d.original_name AS document_name
        FROM fused f
        JOIN chunks c ON c.id = f.id
        JOIN documents d ON d.id = c.document_id
        ORDER BY f.score DESC
        LIMIT ?
        SQL;
}
