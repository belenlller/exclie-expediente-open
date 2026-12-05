#!/usr/bin/env python3
"""
Generador de la geometría clínica de los mapas de dermatomas de Exclie.

QUÉ PRODUCE
-----------
Este script NO dibuja la figura bonita. Produce la capa de VERDAD: los
polígonos por metámera, cada uno con su código clínico, que el médico clickea.
La figura bonita es un ráster aparte (Nano Banana) que va debajo como
decoración; ambas capas comparten el mismo viewBox, así que encajan por
construcción.

    --mode regions     (default)  public/anatomy/regions/{fig}-{view}.json
                                  Lo consume Vue (paths clickeables) y PHP
                                  (relleno del snapshot con imagefilledpolygon).
    --mode silhouette             tools/dermatomes/control/{fig}-{view}.png
                                  Cuerpo blanco sobre negro: entrada de
                                  Nano Banana y máscara de referencia del IoU.
    --mode flat                   public/anatomy/figures/{fig}-{view}-flat.svg
                                  Figura plana de respaldo: si la API de
                                  imágenes falla, el módulo sigue usable.

POR QUÉ ES PARAMÉTRICO
----------------------
Cambiar la anatomía es editar SIL_MALE/SIL_FEMALE y las tablas de bandas de
abajo, y regenerar. Ambas capas se recalculan juntas, así que nunca se
desalinean entre sí. Los SVG jamás se editan a mano.

USO
---
    python3 tools/dermatomes/build_dermatome_svg.py                 # regiones
    python3 tools/dermatomes/build_dermatome_svg.py --mode silhouette
    python3 tools/dermatomes/build_dermatome_svg.py --mode flat
"""

import argparse
import json
from pathlib import Path

W, H = 420, 980
CX = W / 2

ROOT = Path(__file__).resolve().parents[2]
OUT_REGIONS = ROOT / "public" / "anatomy" / "regions"
OUT_FIGURES = ROOT / "public" / "anatomy" / "figures"
OUT_CONTROL = Path(__file__).resolve().parent / "control"

VIEWS = [(f, v) for f in ("male", "female") for v in ("anterior", "posterior")]

# Los nombres DEBEN coincidir con dermatomes.region (el catálogo clínico manda).
REGION_COLOR = {
    "trigeminal": "#f2b8c6",
    "cervical": "#a5c8f0",
    "toracic": "#a8dcc0",
    "lumbar": "#f5d79b",
    "sacro": "#c9b3e8",
}


# ---------------------------------------------------------------------------
# Silueta: semi-ancho del cuerpo a cada altura. Editar aquí cambia la figura.
# ---------------------------------------------------------------------------
SIL_MALE = [
    (20, 0), (34, 46), (58, 60), (104, 62), (128, 30), (150, 26),
    (168, 30), (182, 96), (196, 104), (250, 100), (330, 92),
    (400, 86), (452, 96), (500, 104), (548, 100),
    (566, 96), (580, 92),
    (600, 88), (700, 78), (800, 62), (900, 50), (946, 46),
]
SIL_FEMALE = [
    (20, 0), (34, 44), (58, 57), (104, 59), (128, 28), (150, 24),
    (168, 28), (182, 86), (196, 94), (250, 92), (330, 84),
    (400, 74), (452, 84), (500, 98), (548, 100),
    (566, 98), (580, 94),
    (600, 90), (700, 78), (800, 60), (900, 48), (946, 44),
]


def half_width(sil, y):
    if y <= sil[0][0]:
        return sil[0][1]
    if y >= sil[-1][0]:
        return sil[-1][1]
    for (y0, w0), (y1, w1) in zip(sil, sil[1:]):
        if y0 <= y <= y1:
            t = 0 if y1 == y0 else (y - y0) / (y1 - y0)
            return w0 + (w1 - w0) * t
    return sil[-1][1]


def band(sil, y0, y1, x_from=-1.0, x_to=1.0, steps=8):
    """Banda horizontal recortada a la silueta. x en [-1,1] sobre el semi-ancho."""
    top, bot = [], []
    for i in range(steps + 1):
        y = y0 + (y1 - y0) * i / steps
        hw = half_width(sil, y)
        top.append((CX + hw * x_from, y))
        bot.append((CX + hw * x_to, y))
    return top + list(reversed(bot))


def limb(x_top, y_top, x_bot, y_bot, w_top, w_bot, steps=6):
    """Segmento de extremidad: tronco-cónico entre dos puntos."""
    left, right = [], []
    for i in range(steps + 1):
        t = i / steps
        x = x_top + (x_bot - x_top) * t
        y = y_top + (y_bot - y_top) * t
        w = w_top + (w_bot - w_top) * t
        left.append((x - w, y))
        right.append((x + w, y))
    return left + list(reversed(right))


def to_path(points):
    """Solo M/L/Z: polilíneas puras, para que PHP pueda rellenarlas con
    imagefilledpolygon sin necesitar un rasterizador de SVG."""
    return "M " + " L ".join(f"{x:.1f},{y:.1f}" for x, y in points) + " Z"


def centroid(points):
    n = len(points)
    return [round(sum(p[0] for p in points) / n, 1), round(sum(p[1] for p in points) / n, 1)]


def area(points):
    """Área por la fórmula del cordón. Sirve para probar que la zona es clickeable."""
    s = 0.0
    for i in range(len(points)):
        x1, y1 = points[i]
        x2, y2 = points[(i + 1) % len(points)]
        s += x1 * y2 - x2 * y1
    return abs(s) / 2


# ---------------------------------------------------------------------------
# Definición clínica. Cada entrada produce polígonos por LADO del cuerpo, para
# que la marca pueda prellenar left_anterior / right_posterior, etc. — los 4
# valores del enum `side` que la UI anterior no podía alcanzar.
# ---------------------------------------------------------------------------

TRUNK_ANTERIOR = [
    ("V1", "trigeminal", 18, 50), ("V2", "trigeminal", 50, 76), ("V3", "trigeminal", 76, 106),
    ("C3", "cervical", 106, 140), ("C4", "cervical", 140, 200),
    ("T2", "toracic", 200, 226), ("T3", "toracic", 226, 250), ("T4", "toracic", 250, 276),
    ("T5", "toracic", 276, 300), ("T6", "toracic", 300, 326), ("T7", "toracic", 326, 350),
    ("T8", "toracic", 350, 376), ("T9", "toracic", 376, 402), ("T10", "toracic", 402, 430),
    ("T11", "toracic", 430, 458), ("T12", "toracic", 458, 488), ("L1", "lumbar", 488, 546),
]

TRUNK_POSTERIOR = [
    ("C2", "cervical", 18, 68), ("C3", "cervical", 68, 116), ("C4", "cervical", 116, 200),
    ("T1", "toracic", 200, 222), ("T2", "toracic", 222, 246), ("T3", "toracic", 246, 270),
    ("T4", "toracic", 270, 294), ("T5", "toracic", 294, 318), ("T6", "toracic", 318, 342),
    ("T7", "toracic", 342, 366), ("T8", "toracic", 366, 390), ("T9", "toracic", 390, 414),
    ("T10", "toracic", 414, 440), ("T11", "toracic", 440, 466), ("T12", "toracic", 466, 494),
    ("L1", "lumbar", 494, 524), ("L2", "lumbar", 524, 556), ("L3", "lumbar", 556, 620),
]

# Perineo: circunferencial alrededor de la línea media, NO se parte por lado.
# Con holgura suficiente para clickear (antes S4/S5 eran tiras de pocos píxeles).
PERINEO = [
    ("S3", "sacro", 556, 620, -0.46, 0.46),
    ("S4", "sacro", 566, 612, -0.30, 0.30),
    ("S5", "sacro", 576, 604, -0.17, 0.17),
]

LEGS_ANTERIOR = [
    ("L2", "lumbar", 546, 648, 0.0, 1.0),
    ("L3", "lumbar", 648, 742, 0.0, 1.0),
    ("L4", "lumbar", 742, 880, 0.0, 0.5),
    ("L5", "lumbar", 742, 880, 0.5, 1.0),
    ("S1", "sacro", 880, 946, 0.0, 1.0),
]
LEGS_POSTERIOR = [
    ("S2", "sacro", 620, 742, 0.0, 1.0),
    ("L4", "lumbar", 742, 880, 0.0, 0.5),
    ("L5", "lumbar", 742, 880, 0.5, 1.0),
    ("S1", "sacro", 880, 946, 0.0, 1.0),
]

# La cabeza termina aquí: las bandas faciales se recortan a esta altura en lugar
# de usar <clipPath>, para que el JSON no necesite semántica de recorte.
HEAD_BOTTOM = 108


def regions_for(figure, view):
    """Devuelve [(code, region, bodySide, puntos)] de una vista."""
    sil = SIL_MALE if figure == "male" else SIL_FEMALE
    out = []

    trunk = TRUNK_ANTERIOR if view == "anterior" else TRUNK_POSTERIOR
    for code, region, y0, y1 in trunk:
        alto = min(y1, HEAD_BOTTOM) if y1 <= HEAD_BOTTOM + 1 else y1
        for lado, (a, b) in (("left", (-1.0, 0.0)), ("right", (0.0, 1.0))):
            out.append((code, region, lado, band(sil, y0, alto, a, b)))

    # Miembro superior: los segmentos ya nacen por lado.
    medial = "T1" if view == "anterior" else "T2"
    for s, lado in ((-1, "left"), (1, "right")):
        x0, y0 = CX + s * 86, 206
        x1, y1 = CX + s * 138, 330
        x2, y2 = CX + s * 176, 452
        x3, y3 = CX + s * 190, 508
        out += [
            ("C5", "cervical", lado, limb(x0, y0, x1, y1, 27, 21)),
            ("C6", "cervical", lado, limb(x1, y1, x2, y2, 21, 16)),
            ("C7", "cervical", lado, limb(x2, y2, x3, y3, 16, 13)),
            ("C8", "cervical", lado, limb(x1 - s * 12, y1 + 16, x2 - s * 8, y2 + 6, 9, 8)),
            (medial, "toracic", lado, limb(x0 - s * 6, y0 + 18, x1 - s * 14, y1 - 4, 10, 9)),
        ]

    if view == "posterior":
        for code, region, y0, y1, a, b in PERINEO:
            out.append((code, region, "center", band(sil, y0, y1, a, b)))

    legs = LEGS_ANTERIOR if view == "anterior" else LEGS_POSTERIOR
    for code, region, y0, y1, a, b in legs:
        for s, lado in ((-1, "left"), (1, "right")):
            lo, hi = 0.06, 1.0
            xa = s * (lo + (hi - lo) * a)
            xb = s * (lo + (hi - lo) * b)
            out.append((code, region, lado, band(sil, y0, y1, min(xa, xb), max(xa, xb))))

    return out


def silhouette_points(sil):
    right = [(CX + half_width(sil, y), y) for y, _ in sil]
    left = [(CX - half_width(sil, y), y) for y, _ in sil]
    return right + list(reversed(left))


# ---------------------------------------------------------------------------
# Modos de salida
# ---------------------------------------------------------------------------

def build_regions(figure, view):
    regions = [{
        "uid": f"{code}-{lado}",
        "code": code,
        "region": region,
        "bodySide": lado,
        "d": to_path(pts),
        "centroid": centroid(pts),
        "area": round(area(pts)),
    } for code, region, lado, pts in regions_for(figure, view)]

    return {
        "viewBox": [0, 0, W, H],
        "figure": figure,
        "view": view,
        "colors": REGION_COLOR,
        "regions": regions,
    }


def build_flat_svg(figure, view):
    """Figura plana de respaldo: las mismas regiones, pintadas y visibles."""
    sil = SIL_MALE if figure == "male" else SIL_FEMALE
    partes = [
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" '
        f'width="{W}" height="{H}" role="img" '
        f'aria-label="Mapa de dermatomas — {figure} {view}">',
        "<style>.z{stroke:#5b6470;stroke-width:.8;stroke-linejoin:round}"
        ".o{fill:none;stroke:#39424e;stroke-width:1.6}</style>",
        f'<g data-figure="{figure}" data-side="{view}">',
    ]
    for code, region, lado, pts in regions_for(figure, view):
        partes.append(
            f'<path class="z" data-dermatome="{code}" data-region="{region}" '
            f'data-body-side="{lado}" fill="{REGION_COLOR[region]}" d="{to_path(pts)}">'
            f"<title>{code}</title></path>"
        )
    partes.append(f'<path class="o" d="{to_path(silhouette_points(sil))}"/>')
    partes.append("</g></svg>")
    return "\n".join(partes)


def build_silhouette_png(figure, view, path):
    """
    Cuerpo blanco sobre negro: referencia estructural para Nano Banana y máscara
    del IoU.

    Se pinta la UNIÓN de todas las regiones, no el perfil del tronco: los brazos
    viven en polígonos aparte, así que usar solo la silueta producía un bloque
    sin extremidades. Contra esa referencia, una figura humana correcta sacaba
    IoU 0.58 — el modelo acertaba y la medición decía que no.

    Como referencia es además la definición exacta de lo que importa: el área
    donde el médico puede clickear.
    """
    try:
        import cairosvg
    except ImportError:
        print("  ! falta cairosvg (pip install cairosvg) — se omite la silueta")
        return False

    piezas = [
        f'<path fill="#ffffff" d="{to_path(pts)}"/>'
        for _, _, _, pts in regions_for(figure, view)
    ]
    svg = (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}">'
        f'<rect width="{W}" height="{H}" fill="#000000"/>'
        f'<g stroke="#ffffff" stroke-width="2">{"".join(piezas)}</g>'
        "</svg>"
    )
    cairosvg.svg2png(bytestring=svg.encode(), write_to=str(path),
                     output_width=W, output_height=H)
    return True


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--mode", choices=["regions", "silhouette", "flat"], default="regions")
    args = ap.parse_args()

    if args.mode == "regions":
        OUT_REGIONS.mkdir(parents=True, exist_ok=True)
        for figure, view in VIEWS:
            data = build_regions(figure, view)
            path = OUT_REGIONS / f"{figure}-{view}.json"
            path.write_text(json.dumps(data, separators=(",", ":")), encoding="utf-8")
            codigos = {r["code"] for r in data["regions"]}
            minima = min(r["area"] for r in data["regions"])
            print(f"  {path.name}: {len(data['regions'])} polígonos, {len(codigos)} códigos, "
                  f"área mínima {minima}, {path.stat().st_size // 1024} KB")

    elif args.mode == "silhouette":
        OUT_CONTROL.mkdir(parents=True, exist_ok=True)
        for figure, view in VIEWS:
            path = OUT_CONTROL / f"{figure}-{view}.png"
            if build_silhouette_png(figure, view, path):
                print(f"  {path.name}: {path.stat().st_size // 1024} KB")

    else:
        OUT_FIGURES.mkdir(parents=True, exist_ok=True)
        for figure, view in VIEWS:
            path = OUT_FIGURES / f"{figure}-{view}-flat.svg"
            path.write_text(build_flat_svg(figure, view), encoding="utf-8")
            print(f"  {path.name}: {path.stat().st_size // 1024} KB")


if __name__ == "__main__":
    main()
