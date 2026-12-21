"""
Genera los PDFs de ejemplo a partir de content.py (todo ficticio).

Se ejecuta en un contenedor desechable con la imagen del servicio ml, sin instalar
nada en el equipo (ver samples/README.md):

    python generate.py            -> crea pdf/<recurso>/<archivo>.pdf
    python generate.py --check    -> además extrae el texto con pypdf para verificar
"""

import sys
import unicodedata
from pathlib import Path

from fpdf import FPDF
from fpdf.fonts import FontFace

from content import DOCUMENTS, EMPRESA

OUT = Path(__file__).parent / "pdf"
NAVY = (22, 52, 96)


def slug(text: str) -> str:
    """'Seguridad y Salud' -> 'seguridad-y-salud' (nombre de carpeta sin tildes)."""
    ascii_text = unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode()
    return "-".join(ascii_text.lower().split())


class DocumentPdf(FPDF):
    def __init__(self, doc: dict):
        super().__init__(format="A4")
        self.doc = doc
        self.set_margins(22, 20, 22)
        self.set_auto_page_break(True, margin=22)
        self.set_title(doc["title"])
        self.set_author(f"{EMPRESA} (empresa ficticia)")

    def header(self):
        self.set_font("Helvetica", "B", 9)
        self.set_text_color(*NAVY)
        self.cell(0, 5, EMPRESA, new_x="LMARGIN", new_y="NEXT")
        self.set_font("Helvetica", "", 8)
        self.set_text_color(120, 120, 120)
        self.cell(0, 4, "Documento ficticio para demostración", new_x="LMARGIN", new_y="NEXT")
        self.set_draw_color(*NAVY)
        self.line(self.l_margin, self.get_y() + 1, self.w - self.r_margin, self.get_y() + 1)
        self.ln(6)

    def footer(self):
        self.set_y(-15)
        self.set_font("Helvetica", "", 8)
        self.set_text_color(120, 120, 120)
        d = self.doc
        self.cell(0, 5, f"{d['code']} - Versión {d['version']} - {d['date']}", align="L")
        self.set_x(self.l_margin)
        self.cell(0, 5, f"Página {self.page_no()} de {{nb}}", align="R")

    def title_block(self):
        d = self.doc
        self.set_font("Helvetica", "B", 16)
        self.set_text_color(*NAVY)
        self.multi_cell(0, 8, d["title"], new_x="LMARGIN", new_y="NEXT")
        self.set_font("Helvetica", "", 9)
        self.set_text_color(90, 90, 90)
        self.cell(0, 5, f"Código: {d['code']}   |   Versión: {d['version']}   |   Vigente desde: {d['date']}",
                  new_x="LMARGIN", new_y="NEXT")
        self.ln(5)

    def section(self, heading: str, blocks: list):
        self.set_font("Helvetica", "B", 12)
        self.set_text_color(*NAVY)
        self.multi_cell(0, 7, heading, new_x="LMARGIN", new_y="NEXT")
        self.ln(1)
        self.set_text_color(30, 30, 30)
        for kind, value in blocks:
            getattr(self, f"block_{kind}")(value)
        self.ln(3)

    def block_p(self, text: str):
        self.set_font("Helvetica", "", 10.5)
        self.multi_cell(0, 5.6, text, new_x="LMARGIN", new_y="NEXT")
        self.ln(2)

    def block_ul(self, items: list):
        self.set_font("Helvetica", "", 10.5)
        for item in items:
            self.set_x(self.l_margin + 4)
            self.multi_cell(0, 5.6, f"- {item}", new_x="LMARGIN", new_y="NEXT")
        self.ln(2)

    def block_table(self, rows: list):
        self.set_font("Helvetica", "", 9.5)
        heading = FontFace(emphasis="BOLD", color=(255, 255, 255), fill_color=NAVY)
        with self.table(headings_style=heading, line_height=5.5, padding=1.5,
                        cell_fill_color=(240, 244, 250), cell_fill_mode="ROWS") as table:
            for row in rows:
                r = table.row()
                for cell in row:
                    r.cell(cell)
        self.ln(3)


def build(doc: dict) -> Path:
    pdf = DocumentPdf(doc)
    pdf.add_page()
    pdf.title_block()
    for heading, blocks in doc["sections"]:
        pdf.section(heading, blocks)

    path = OUT / slug(doc["resource"]) / doc["file"]
    path.parent.mkdir(parents=True, exist_ok=True)
    pdf.output(str(path))
    return path


def check(path: Path) -> str:
    """Extrae el texto como lo hará el servicio ml, para confirmar que es legible."""
    from pypdf import PdfReader

    reader = PdfReader(str(path))
    text = "".join(page.extract_text() or "" for page in reader.pages)
    return f"{len(reader.pages)} pág, {len(text.split())} palabras"


if __name__ == "__main__":
    for doc in DOCUMENTS:
        path = build(doc)
        info = check(path) if "--check" in sys.argv else ""
        print(f"{path.relative_to(OUT)}  {info}")
