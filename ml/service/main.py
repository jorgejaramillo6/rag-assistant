import io

from fastapi import FastAPI, File, HTTPException, UploadFile
from fastembed import TextEmbedding
from pydantic import BaseModel, Field
from pypdf import PdfReader
from pypdf.errors import PdfReadError

# Nombre del modelo y dimensión. Deben coincidir con vector(384) en Postgres.
MODEL_NAME = "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2"
EMBEDDING_DIM = 384

# Tamaño de cada chunk y cuántas palabras se repiten con el anterior.
CHUNK_WORDS = 100
OVERLAP_WORDS = 20

app = FastAPI(title="RAG ML service")

# Se carga UNA vez al arrancar el servicio (no en cada petición).
embedder = TextEmbedding(model_name=MODEL_NAME, cache_dir="/models")


# --- Contratos de entrada y salida ---

class EmbedRequest(BaseModel):
    texts: list[str] = Field(min_length=1, max_length=256)


class EmbedResponse(BaseModel):
    model: str
    dim: int
    vectors: list[list[float]]


class ChunkOut(BaseModel):
    # Mismas columnas que la tabla chunks de Laravel.
    page: int
    chunk_index: int
    content: str
    embedding: list[float]


class ProcessResponse(BaseModel):
    pages: int
    chunks: list[ChunkOut]


# --- Lógica de chunking ---

def chunk_words(text: str) -> list[str]:
    """
    Corta un texto en trozos de CHUNK_WORDS palabras, traslapados, CONSERVANDO
    los saltos de línea. En una tabla cada fila es una línea: si se aplanan,
    "Área Presupuesto Real / Operaciones 620 672" queda como una sola tira de
    números y el modelo no sabe qué número corresponde a qué columna.
    """
    # Cada palabra recuerda si cerraba una línea, para reconstruirla después
    words: list[tuple[str, bool]] = []
    for line in text.splitlines():
        line_words = line.split()
        words += [(w, i == len(line_words) - 1) for i, w in enumerate(line_words)]

    step = CHUNK_WORDS - OVERLAP_WORDS  # cuánto avanza cada chunk: 80 palabras
    chunks = []

    for start in range(0, len(words), step):
        piece = words[start:start + CHUNK_WORDS]
        chunks.append("".join(w + ("\n" if ends_line else " ") for w, ends_line in piece).strip())
        if start + CHUNK_WORDS >= len(words):
            break  # este chunk ya llegó al final; no crear uno repetido

    return chunks


# --- Endpoints ---

@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/embed")
def embed(request: EmbedRequest) -> EmbedResponse:
    vectors = [vector.tolist() for vector in embedder.embed(request.texts)]
    return EmbedResponse(model=MODEL_NAME, dim=EMBEDDING_DIM, vectors=vectors)


@app.post("/process")
def process(file: UploadFile = File(...)) -> ProcessResponse:
    # 1. Abrir el PDF desde la memoria (no se guarda en disco).
    try:
        reader = PdfReader(io.BytesIO(file.file.read()))
    except PdfReadError:
        raise HTTPException(status_code=422, detail="El archivo no es un PDF válido.")

    # 2. Extraer texto página por página y cortarlo en chunks.
    pieces = []  # lista de (número de página, texto del chunk)
    for page_number, page in enumerate(reader.pages, start=1):
        text = page.extract_text() or ""  # páginas sin texto devuelven None
        for content in chunk_words(text):
            pieces.append((page_number, content))

    if not pieces:
        raise HTTPException(
            status_code=422,
            detail="El PDF no tiene texto extraíble (puede ser un escaneo).",
        )

    # 3. Generar todos los vectores de una vez (en lote es mucho más rápido).
    vectors = list(embedder.embed([content for _, content in pieces]))

    # 4. Armar la respuesta: cada chunk con su página, posición, texto y vector.
    chunks = []
    for index, (page_number, content) in enumerate(pieces):
        chunks.append(ChunkOut(
            page=page_number,
            chunk_index=index,
            content=content,
            embedding=vectors[index].tolist(),
        ))

    return ProcessResponse(pages=len(reader.pages), chunks=chunks)