# Diseño: asistente de documentos para una empresa

> Los empleados de una empresa preguntan en lenguaje natural sobre los documentos internos
> y reciben respuestas **con la fuente exacta** (documento y página). Cada persona ve
> **solo las áreas que le corresponden**, y **ningún dato sale de la empresa**: el modelo
> de lenguaje corre en un servidor propio (Ollama).

## Decisiones principales

| Decisión | Elección | Por qué |
|---|---|---|
| Alcance | Una sola empresa por instalación | Más simple; cubre el caso real de una empresa que lo instala para sí misma |
| Organización del conocimiento | **Colecciones** (RRHH, Operaciones, Seguridad…) + documento puntual opcional | Las personas piensan en áreas, no en archivos; permite permisos por área |
| Permisos | Perfiles con menús y recursos (lectura / gestión) | Como en los sistemas corporativos: se administra por cargo, no persona a persona; por documento sería demasiado fino |
| Tipo de documento | Por documento, lista cerrada, lo clasifica el LLM al procesar (Fase 3). Sin campo "área": el recurso ya es el área | Una carpeta mezcla tipos; lista cerrada = filtrable y medible. Se usa para presentar (saludo, sugerencias, filtros), **no** para filtrar la búsqueda: una mala clasificación escondería documentos |
| Modelo de lenguaje | Solo local (Ollama, `qwen2.5:3b`) | Privacidad: los datos no salen de la empresa. La interfaz `ChatModel` permite cambiar de proveedor |
| Estilo de IA | **Workflow** (pasos fijos) con un toque agéntico acotado | Predecible, rápido y medible. Con un modelo de 3B el uso libre de herramientas no es confiable |
| Alcance funcional | Solo documentos | El módulo de operaciones (OTs) queda fuera de este proyecto |

## Permisos: usuario → perfil → menús + recursos

- Un **recurso** es una carpeta de la empresa (Recursos Humanos, Operaciones…). En el código es
  `DocumentCollection` (tabla `collections`). Cada documento vive en un recurso.
- Un **perfil** define qué **menús** ve (`App\Enums\Menu`) y a qué recursos accede, con un nivel:
  **Lectura** (ver y preguntar) o **Gestión** (además subir y borrar).
- Cada **usuario** tiene un perfil. Sin perfil solo ve el Inicio.
- El perfil **Administrador** (`is_admin`) ve todos los menús y todos los recursos, incluso los
  que se creen después. No se puede borrar, y un admin no puede quitarse ese perfil.

| Menú | Ruta | Protegido con |
|---|---|---|
| Inicio | `/dashboard` | siempre visible |
| Documentos | `/documents` | `menu:documents` |
| Asistente | `/chat` | `menu:chat` |
| Usuarios / Perfiles / Recursos | `/admin/...` | `menu:admin.users`, `menu:admin.profiles`, `menu:admin.resources` |

Esconder un menú en el frontend no es seguridad: el middleware `EnsureMenuAccess` revisa lo
mismo en el backend en cada petición. No hay registro público: los usuarios los crea un
administrador.

## Regla de acceso (se aplica en cada búsqueda)

```
documentos buscables =
      documentos en recursos que da el perfil del usuario (Administrador: todos)
    ∩ colecciones elegidas en la conversación (si no eligió, todas las suyas)
    ∩ documento elegido en la conversación (si eligió uno)
    ∩ estado = ready
```

Se implementa en un solo lugar (`DocumentAccess`) y la usa la búsqueda híbrida. Los tests de
aislamiento verifican que un perfil nunca recibe fragmentos de un recurso que no tiene asignado.

## Pipeline de cada mensaje

```
① Router de intención   charla ("hola", "¿qué puedes hacer?") → se presenta, nombra sus
                        colecciones y sugiere preguntas
                        documentos → sigue ↓
② Reescritura           usa el historial: "¿y los extralegales?" → pregunta completa
③ Búsqueda híbrida      pgvector + full-text en español, fusión RRF, filtrada por la regla de acceso
④ Respuesta             solo con los fragmentos, citas [n], "No encontré…" si no está
⑤ Feedback              👍/👎 por respuesta; las 👎 alimentan el golden set
```

Toque agéntico acotado: si la búsqueda no trae nada útil, el modelo reformula la pregunta y
busca **una vez más** (como máximo).

## Modelo de datos

```
profiles                 id, name, description, is_admin
profile_menu             profile_id, menu                       ← menús del perfil
users                    + profile_id (nullable)
collections              id (ulid), name, description           ← "recursos" en la UI
collection_profile       collection_id, profile_id, access (read | manage)
documents                + collection_id   (user_id = quién lo subió)
                         + summary, suggested_questions (json)  ← Fase 3
                         + type (contrato | reglamento | politica |
                                 procedimiento | informe | otro) ← Fase 3, lo asigna el LLM
chunks                   sin cambios
conversations            id (ulid), user_id, title, document_id (opcional)
conversation_collection  conversation_id, collection_id         ← alcance del chat
messages                 id, conversation_id, role, content, sources (json),
                         rewritten_query, latency_ms, feedback (+1 / -1 / null)
```

## Roadmap

| Fase | Qué | Listo cuando |
|---|---|---|
| ✅ 0. Núcleo | Ingesta de PDF, búsqueda híbrida, streaming, chat, evaluación | Hecho |
| 1. Empresa | Perfiles, menús, recursos, mantenedores de administración, diseño corporativo, migrar documentos existentes | Un perfil no puede ver ni buscar en un recurso ajeno, ni entrar a un menú que no tiene (con tests) |
| 2. Conversaciones | Historial, memoria, reescritura, router de charla, selector de alcance | "¿y los extralegales?" se responde bien; "hola" saluda y nombra sus colecciones |
| 3. Inteligencia del documento | Resumen, tipo de documento y preguntas sugeridas al procesar, 👍/👎, panel del admin | Al subir un PDF se ve su resumen y su tipo; el admin ve las preguntas sin respuesta |
| 4. Calidad y entrega | Tests (Pest) + CI, documentos de ejemplo, setup en un comando, modo CPU, README con métricas y video | Alguien clona el repo y lo tiene funcionando en ~10 minutos |

## Métricas de calidad (golden set, `php artisan rag:eval`)

| Corrida | Recall@5 | MRR | Exactitud | Citas | Rechazo correcto |
|---|---|---|---|---|---|
| Baseline (full-text `simple`) | 71% | 0.50 | 83% | 83% | 100% |
| Stemming en español + unaccent | 86% | 0.71 | 100% | 86–100% | 100% |
| Golden set v2 (15 preguntas) | 100% | 0.76 | 91% | 92% | 100% |
| Fase 1: acceso por perfiles (solo búsqueda) | 100% | 0.81 | — | — | — |
| +9 documentos de ejemplo, texto aplanado | 100% | 0.77 | 82% | 83% | 100% |
| Chunks conservan saltos de línea (tablas) | 100% | 0.73 | 82% | 83% | 100% |
| Golden set v3: 32 preguntas, 10 documentos, acierto por documento + página | 100% | 0.84 | 82% | 83% | 100% |

| Fase 2, sin "entender" (`--no-understand`, misma corrida de control) | 100% | 0.84 | 86% | 86% | 100% |
| Fase 2: entender + recurso inferido por el modelo | **48%** | 0.47 | 43% | 88% | 67% |
| Fase 2: entender + búsqueda doble fusionada (sin recurso) | 100% | 0.85 | 89% | 93% | 100% |

| Golden set v4 (35 preguntas, 3 de seguimiento), sin entender ni memoria | 100% | 0.84 | 77% | 78% | 100% |
| Golden set v4, con entender + memoria (últimos 3 intercambios) | 100% | 0.89 | 90% | 94% | 100% |

| Golden set v4, + intención «catálogo» | 100% | 0.85 | 87% | 91% | 100% |

**Catálogo:** "¿qué documentos puedo ver?" / "¿qué hay en Finanzas?" no se buscan en los fragmentos
(no hay un fragmento que liste documentos): la lista sale de la base de datos con `DocumentAccess`,
en menos de 1 s y sin poder inventar. Ninguna pregunta del golden set se clasificó como catálogo;
la baja de 90% a 87% en exactitud son 2 respuestas con la fuente correcta en el top 5 (ruido del 3B).
Probado a mano: el 3B clasificaba "¿cuál es el presupuesto del área de Operaciones?" como catálogo
(4 de 4 veces) por nombrar un recurso. Por eso "catalog" solo se acepta si el mensaje habla de
documentos, archivos o recursos (`QueryUnderstanding::CATALOG_WORDS`); si no, se busca.

| Golden set v4, + alcance por documento (click o código nombrado) | 100% | 0.85 | 90% | 88% | 100% |

| Redacción: reglas largas + ejemplo de tabla | 100% | 0.85 | 84% | 97% | 100% |
| Redacción: reglas cortas, sin ejemplo | 100% | 0.85 | 87% | **25%** | 100% |
| Redacción: reglas originales + "no copies tablas" + ejemplo corto (elegida) | 100% | 0.85 | 87% | 97% | 100% |

| Modelo 7B redacta, 3B entiende (RTX 2050 4 GB: 55% CPU / 45% GPU) | 100% | 0.85 | 90% | 100% | 100% |
| Modelo 7B en ambos pasos (misma GPU) | 100% | 0.88 | **94%** | 100% | 100% |

| Llamado a funciones, 3B, sin protección | **19%** | 0.19 | 16% | 19% | 33% |
| Llamado a funciones, 3B + protección (usó herramientas en 7 de 35) | 100% | 0.85 | 84% | 100% | 100% |
| Llamado a funciones, 7B + protección (usó herramientas en 15 de 35) | 97% | 0.84 | 94% | 100% | 100% |

**Flujo fijo vs llamado a funciones** (`ASSISTANT_MODE=workflow|tools`, `ToolPlanner`): el modelo
elige entre `buscar_en_documentos` y `listar_documentos`; el código las ejecuta con `DocumentAccess`.
Bucle acotado (2 vueltas × 2 herramientas), vuelta al flujo fijo si el modelo falla, traza por paso
en el chat, en `rag:eval` y en el log `rag.tools`. Medido: el 3B casi nunca llama herramientas (respondía
con otra pregunta: recall 19%). Con la protección "sin herramientas → flujo fijo" vuelve a 100%, pero
no supera al flujo fijo y es más lento (4,7 s vs 2,5 s con 3B; 29 s vs 15 s con 7B). **Se mantiene el
flujo fijo por defecto**: con un catálogo de herramientas tan chico, decidir con código es más
confiable y barato. El modo herramientas queda para cuando haya más herramientas que un flujo fijo
no pueda cubrir (ej: consultas a una API de órdenes de trabajo).

**3B vs 7B:** el 7B responde mejor (94% vs 87%, lee bien las tablas de aprobación) pero en una GPU de
4 GB no cabe y corre mitad en CPU: 15 s promedio vs 2,5 s. Mezclar 3B y 7B es peor (18 s) porque
Ollama alterna los dos modelos en memoria. Se deja configurable con `OLLAMA_MODEL`; el 3B es el
valor por defecto para este equipo, el 7B para un servidor con ≥ 8 GB de VRAM.

**Redacción clara:** el 3B copiaba filas de tablas ("Alojamiento en regiones (tope por noche) $70.000")
y empezaba con la cita. Con un prompt largo se rendía más ("No encontré…" con la fuente correcta);
con uno corto dejaba de citar. Se eligió el intermedio: oraciones completas y cita al final.

**Alcance por documento:** el catálogo y las fuentes del chat son clickeables; el documento elegido
queda fijado ("Buscando solo en: X") y se envía como `document_id`. Si el mensaje nombra el código
("FI-INF-008") o el título de un documento **propio**, se fija solo y gana sobre "catálogo". Un id
ajeno da 404 en la API y, aun si llegara a `prepare`, `SearchScope` deja la búsqueda vacía.

**Memoria:** el paso "entender" recibe los últimos 3 intercambios y devuelve la pregunta completa
("¿y los extralegales?" → "¿cuántos días extralegales de vacaciones tengo?"). Con esa pregunta se
busca y se redacta. Las conversaciones (`conversations`, `messages`) son privadas: una ajena da 404.

**Lección de la Fase 2:** dejar que el modelo de 3B eligiera en qué recurso buscar hundió el recall
a 48% (elegía mal casi siempre, aun con instrucciones explícitas). Se eliminó: el alcance lo elige
el usuario. La reescritura se mantiene porque se busca con la pregunta original **y** con la
reescrita, fusionadas con RRF: una mala reescritura solo agrega candidatos, no quita los buenos.
Con un modelo de 3B, diferencias de ±3 puntos en exactitud entre corridas pueden ser ruido.

Desde v3 una fuente cuenta solo si coincide el **documento** y la página (`sources` en
`eval/questions.json`); antes bastaba la página, lo que con varios PDFs daba falsos aciertos.
Las corridas anteriores a v3 no son comparables 1 a 1 con las siguientes.
