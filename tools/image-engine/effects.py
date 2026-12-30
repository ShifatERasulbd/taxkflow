"""
Looks applied to a picture after Stable Diffusion has drawn it.

Stable Diffusion 1.5 is poor at some kinds of picture (real pixel art, flat vector shapes, clean line work), so
the engine draws a picture in a matching way and these functions finish the look. They use PIL and numpy only,
so they run (and are tested) without the model.

Every function takes a PIL image and returns a PIL image of the same size.
"""

import numpy as np

from PIL import Image, ImageChops, ImageEnhance, ImageFilter, ImageOps


def to_sketch(picture: Image.Image) -> Image.Image:
    """A pencil sketch (colour dodge of the grey picture over its blurred negative)."""

    grey = ImageOps.grayscale(picture)

    blurred = ImageOps.invert(grey).filter(
        ImageFilter.GaussianBlur(max(2, min(grey.size) // 50))
    )

    a = np.asarray(grey, dtype=np.float32)
    b = np.asarray(blurred, dtype=np.float32)

    sketch = Image.fromarray(
        np.clip(a * 255.0 / (255.0 - b + 1.0), 0, 255).astype(np.uint8)
    )

    return ImageOps.autocontrast(sketch, cutoff=1)


def to_lineart(picture: Image.Image) -> Image.Image:
    """Clean black lines on white."""

    lines = to_sketch(picture).point(lambda value: 0 if value < 200 else 255)

    return lines.filter(ImageFilter.MinFilter(3))


def to_pixel(picture: Image.Image, cells: int = 64, colours: int = 24) -> Image.Image:
    """
    Pixel art: the picture is shrunk to about `cells` squares on its short side, its colours are cut to a small
    palette, and it is blown up again with hard square pixels.
    """

    picture = picture.convert("RGB")
    width, height = picture.size

    block = max(2, round(min(width, height) / cells))
    small = picture.resize(
        (max(1, width // block), max(1, height // block)),
        Image.Resampling.BOX,
    )
    small = small.quantize(
        colors=colours,
        method=Image.Quantize.MEDIANCUT,
        dither=Image.Dither.NONE,
    ).convert("RGB")

    return small.resize((width, height), Image.Resampling.NEAREST)


def to_flat(picture: Image.Image, colours: int = 12) -> Image.Image:
    """Flat vector look: smoothed, then cut to a handful of solid colours."""

    smooth = picture.convert("RGB").filter(ImageFilter.MedianFilter(5))
    smooth = smooth.filter(ImageFilter.SMOOTH_MORE)

    flat = smooth.quantize(
        colors=colours,
        method=Image.Quantize.MEDIANCUT,
        dither=Image.Dither.NONE,
    )

    # Removes single stray pixels at the borders between colour areas
    return flat.filter(ImageFilter.ModeFilter(5)).convert("RGB")


def _edges(picture: Image.Image, strength: float = 0.5) -> Image.Image:
    """
    Outlines of the picture: white where there is an edge, black elsewhere. `strength` is the share of the
    strongest edges that is kept (lower: fewer, cleaner lines).
    """

    grey = ImageOps.grayscale(picture).filter(ImageFilter.GaussianBlur(1.2))
    edges = np.asarray(grey.filter(ImageFilter.FIND_EDGES), dtype=np.float32)

    top = float(np.percentile(edges, 99.5))
    if top <= 0:
        return Image.new("L", picture.size, 0)

    cut = top * (1.0 - strength) * 0.5
    mask = (edges > cut).astype(np.uint8) * 255

    return Image.fromarray(mask)


def to_comic(picture: Image.Image) -> Image.Image:
    """Comic book: bold flat colours with black ink outlines."""

    rgb = picture.convert("RGB")

    colour = ImageEnhance.Color(to_flat(rgb, 14)).enhance(1.35)
    colour = ImageEnhance.Contrast(colour).enhance(1.1)

    # Ink lines, thickened a little (the lines are black on white, so MinFilter widens them)
    ink = ImageOps.invert(_edges(rgb, 0.55)).filter(ImageFilter.MinFilter(3))

    return ImageChops.multiply(colour, ink.convert("RGB"))


def to_blueprint(picture: Image.Image) -> Image.Image:
    """Technical drawing: pale lines on blueprint blue."""

    lines = _edges(picture, 0.6).filter(ImageFilter.MaxFilter(3))
    size = picture.size

    paper = Image.new("RGB", size, (22, 58, 118))
    ink = Image.new("RGB", size, (232, 242, 255))

    return Image.composite(ink, paper, lines)


def to_stencil(picture: Image.Image) -> Image.Image:
    """Silhouette / stencil: solid black shapes on white."""

    grey = ImageOps.autocontrast(
        ImageOps.grayscale(picture).filter(ImageFilter.GaussianBlur(2)),
        cutoff=2,
    )

    level = float(np.asarray(grey, dtype=np.float32).mean())
    shapes = grey.point(lambda value: 0 if value < level else 255)

    return shapes.filter(ImageFilter.MedianFilter(5)).convert("RGB")


# Engine mode -> the function that finishes the picture ("image" has none: the picture is used as drawn).
EFFECTS = {
    "sketch": to_sketch,
    "lineart": to_lineart,
    "pixel": to_pixel,
    "flat": to_flat,
    "comic": to_comic,
    "blueprint": to_blueprint,
    "stencil": to_stencil,
}
