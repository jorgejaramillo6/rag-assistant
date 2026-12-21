# rag-assistant

Asistente de documentos (RAG) para una empresa. El diseño y las decisiones están en `docs/DESIGN.md`: léelo antes de cambiar algo estructural.

## Estructura

- `app/`: Laravel 12 + Inertia v2 + React 19 + TypeScript + Tailwind (starter kit de React).
- `ml/`: servicio FastAPI (pypdf + fastembed) para extraer texto y generar embeddings (384 dims).
- `docker-compose.yml`: servicios `db` (Postgres 17 + pgvector), `app`, `queue`, `vite`, `ml` y `ollama`.

## Comandos

Todo se ejecuta desde la raíz del repo, dentro de WSL:

- Artisan: `docker compose exec app php artisan <comando>`
- Tests: `docker compose exec app php artisan test`
- Calidad del RAG: `docker compose exec app php artisan rag:eval [--retrieval-only] --label=<nombre>`
- Después de editar un Job: `docker compose restart queue`

## Reglas

- No editar migraciones ya subidas a GitHub: crear una migración nueva.
- Nunca subir `app/.env` ni mostrar su contenido.
- Toda búsqueda de fragmentos pasa por la regla de acceso de `docs/DESIGN.md`; un cambio que la toque necesita un test de aislamiento.
- Medir con `rag:eval` antes y después de cualquier cambio en la búsqueda o en los prompts.
- Textos de la interfaz y comentarios del código en español.
- Datos de ejemplo siempre ficticios.
