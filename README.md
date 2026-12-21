# Portal Documental: asistente de documentos con IA (RAG)

[![CI](https://github.com/jorgejaramillo6/rag-assistant/actions/workflows/ci.yml/badge.svg)](https://github.com/jorgejaramillo6/rag-assistant/actions/workflows/ci.yml)

Los empleados de una empresa preguntan en lenguaje natural sobre sus documentos internos
(reglamentos, procedimientos, políticas, informes) y reciben una respuesta **con la fuente
exacta**: documento y página. Cada persona ve **solo las áreas que le corresponden**, y
**ningún dato sale de la empresa**: el modelo de lenguaje corre en un servidor propio.

> Proyecto de portafolio. La empresa (Norvalle Industrial SpA), sus documentos y sus personas
> son **ficticios**.

```
$ php artisan rag:ask "¿cuántos días de permiso tengo si me caso?"

Entendido:
  intención: documents
  búsqueda:  permiso matrimonio

Fuentes:
  [1] Contrato_FullStack_Ficticio.pdf, pág. 9
  [2] RH-POL-002_Politica_Vacaciones_Permisos_Beneficios.pdf, pág. 1
  ...

Respuesta:
5 días hábiles [2].
```

## Qué hace

- **Respuestas con cita**: cada afirmación lleva [n] y la fuente es clickeable. Si la respuesta
  no está en los documentos, lo dice ("No encontré esa información en tus documentos") en vez de inventar.
- **Permisos por perfil**: usuario → perfil → menús + recursos (lectura o gestión). La regla
  de acceso se aplica en **cada búsqueda**, en un solo lugar (`DocumentAccess`), con tests de aislamiento.
- **Conversación con memoria**: "¿y los extralegales?" se entiende con el historial.
- **Entiende la intención**: un saludo no dispara una búsqueda; "¿qué documentos puedo ver?"
  responde desde la base de datos; nombrar un código (`FI-INF-008`) fija la búsqueda en ese documento.
- **Ingesta asíncrona**: al subir un PDF, una cola extrae el texto, lo divide en fragmentos y
  genera embeddings.
- **Medido**: un set de 35 preguntas con respuesta conocida (`rag:eval`) mide cada cambio de
  búsqueda o de prompt antes de aceptarlo.
- **Administración**: usuarios, perfiles y recursos, con menús protegidos también en el backend.

## Arquitectura

```mermaid
flowchart LR
    U[Navegador<br/>React + Inertia] -->|pregunta| L[Laravel 12]
    L -->|① entender: intención +<br/>pregunta completa| O[Ollama<br/>qwen2.5:3b]
    L -->|② búsqueda híbrida<br/>filtrada por permisos| P[(Postgres 17<br/>+ pgvector)]
    L -->|embedding de la pregunta| M[Servicio ML<br/>FastAPI + fastembed]
    L -->|③ respuesta con citas<br/>en streaming| O
    Q[Worker de colas] -->|PDF → texto → embeddings| M
    Q --> P
```

| Pieza | Tecnología |
|---|---|
| Web | Laravel 12 (PHP 8.4), Inertia v2, React 19, TypeScript, Tailwind v4, shadcn/ui |
| Base de datos | Postgres 17 + pgvector (vectores de 384 dimensiones) |
| Búsqueda | Híbrida: similitud vectorial + full-text en español sin tildes, fusionadas con RRF |
| Embeddings y PDF | Servicio Python (FastAPI, pypdf, fastembed) |
| Modelo de lenguaje | Ollama local, `qwen2.5:3b` por defecto (configurable) |
| Tests | Pest (78 tests), incluidos los de aislamiento de permisos |

### Cada mensaje, paso a paso

1. **Entender**: el modelo devuelve JSON con esquema fijo: intención (documentos, charla o
   catálogo), la pregunta completa usando el historial y una consulta de búsqueda.
2. **Buscar**: con la pregunta original **y** la reescrita, fusionadas. Una mala reescritura
   solo agrega candidatos, no quita los buenos. Siempre dentro de los documentos que el usuario puede ver.
3. **Responder**: solo con los fragmentos encontrados, citando, en streaming.

## Resultados (golden set de 35 preguntas)

| Configuración | Recall@5 | Exactitud | Citas | Rechazo correcto | Tiempo |
|---|---|---|---|---|---|
| Línea base (full-text simple, 15 preguntas) | 71% | 83% | 83% | 100% | — |
| **Flujo fijo, 3B (por defecto)** | **100%** | **87%** | **97%** | **100%** | **2,5 s** |
| Flujo fijo, 7B | 100% | 94% | 100% | 100% | 15 s |
| Llamado a funciones, 3B + protección | 100% | 84% | 100% | 100% | 4,7 s |
| Llamado a funciones, 7B + protección | 97% | 94% | 100% | 100% | 29 s |

Medido en una laptop con una RTX 2050 de 4 GB. La historia completa de corridas está en
[docs/DESIGN.md](docs/DESIGN.md#métricas-de-calidad-golden-set-php-artisan-rageval).

## Decisiones (y lo que mostraron las mediciones)

- **Flujo fijo antes que agente.** Implementé un modo de llamado a funciones
  (`ASSISTANT_MODE=tools`): el modelo elige entre `buscar_en_documentos` y `listar_documentos`,
  con bucle acotado, vuelta al flujo fijo si falla y traza de cada paso. Medido, el modelo de 3B
  casi nunca llamaba herramientas (recall 19%). Con una protección vuelve a 100%, pero no supera
  al flujo fijo y es más lento. Con dos herramientas, decidir con código es más confiable.
- **El usuario elige el alcance, no el modelo.** Cuando el modelo elegía en qué área buscar, el
  recall cayó a 48%. Se quitó: el alcance lo fija el usuario (o el código del documento que nombra).
- **El modelo elige qué buscar, nunca qué puede ver.** Toda herramienta y toda búsqueda pasa por
  `DocumentAccess`; un documento ajeno no se abre aunque el modelo lo pida.
- **Modelo local.** Privacidad primero. La interfaz `ChatModel` permite cambiar de proveedor.
- **Redacción medida.** Tres variantes del prompt de respuesta: la más corta dejaba de citar (25%),
  la más larga se negaba de más. Se eligió la intermedia.

Más detalle en [docs/DESIGN.md](docs/DESIGN.md).

## Levantarlo

Necesitas Docker (en Windows, Docker Desktop con WSL 2) y, para que el modelo responda rápido,
una GPU NVIDIA. Sin GPU funciona igual, más lento: quita el bloque `deploy` del servicio
`ollama` en `docker-compose.yml`.

```bash
git clone https://github.com/jorgejaramillo6/rag-assistant.git
cd rag-assistant
cp app/.env.example app/.env

# Dependencias de PHP y de JavaScript
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps vite npm install

# Levantar todo y preparar la base de datos con los usuarios demo
docker compose up -d
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed

# Descargar el modelo de lenguaje (≈ 2 GB)
docker compose exec ollama ollama pull qwen2.5:3b
```

Abre <http://localhost:8000>.

### Usuarios demo

| Correo | Perfil | Ve |
|---|---|---|
| `admin@portal.test` | Administrador | Todo |
| `rrhh@portal.test` | Analista RRHH | Recursos Humanos (gestión), General |
| `operaciones@portal.test` | Supervisor Operaciones | Operaciones (gestión), Seguridad y Salud, General |
| `colaborador@portal.test` | Colaborador | Solo General, solo el asistente |
| `auditor@portal.test` | Auditor | Usuarios y perfiles, sin documentos |

La contraseña de todos está en `DEMO_PASSWORD`, en
[`app/database/seeders/DemoSeeder.php`](app/database/seeders/DemoSeeder.php). Es solo para uso local.

### Documentos de ejemplo

Entra como `admin@portal.test` → **Documentos** y sube cada PDF de `samples/pdf/<recurso>/` a su
recurso. En [samples/README.md](samples/README.md) hay preguntas para probar, con su respuesta
esperada, y pruebas de permisos entre perfiles.

## Comandos útiles

```bash
# Tests (la primera vez, crea la base de tests)
docker compose exec db createdb -U rag rag_test
docker compose exec app php artisan test

# Preguntar desde la terminal, viendo qué se buscó y qué se encontró
docker compose exec app php artisan rag:ask "¿cuánto es el bono escolar?"    # --user=<id> para otro usuario

# Medir la calidad con el golden set
docker compose exec app php artisan rag:eval --label=mi-cambio
docker compose exec app php artisan rag:eval --retrieval-only    # solo la búsqueda, sin el modelo

# Probar otro modelo o el modo herramientas sin tocar el .env
docker compose exec -e OLLAMA_MODEL=qwen2.5:7b app php artisan rag:eval --label=7b
docker compose exec app php artisan rag:eval --mode=tools --label=herramientas
```

Después de editar un Job: `docker compose restart queue`.

## Limitaciones conocidas

- Con el modelo de 3B, algunas preguntas de seguimiento muy cortas ("¿y recursos humanos?") no se
  completan bien, y a veces lee mal tablas con montos. El 7B lo resuelve, pero necesita ≥ 8 GB de VRAM.
- Solo PDFs con texto: los escaneados necesitarían OCR.
- Una empresa por instalación.
- Ollama no tiene autenticación: debe quedar en una red interna.

## Estructura

```
app/        Laravel + React (Inertia)
ml/         Servicio FastAPI: texto de PDF y embeddings
samples/    PDFs ficticios y su generador
docs/       Diseño, decisiones y métricas
```
