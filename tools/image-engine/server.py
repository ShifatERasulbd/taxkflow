
"""
Local image engine for the AI Assistant.

FastAPI + Stable Diffusion 1.5
CPU-based image generation with background jobs.

Endpoints:
    GET  /health
    POST /jobs
    GET  /jobs/{job_id}
    GET  /jobs/{job_id}/image
    POST /generate

Run:
    uvicorn server:app --host 127.0.0.1 --port 8100

Check:
    curl http://127.0.0.1:8100/health
"""

import io
import logging
import os
import queue
import threading
import time
import uuid

from contextlib import asynccontextmanager
from typing import Literal

import torch

from diffusers import (
    DPMSolverMultistepScheduler,
    StableDiffusionPipeline,
)
from fastapi import FastAPI, HTTPException
from fastapi.responses import JSONResponse, Response
from pydantic import BaseModel, Field

from effects import EFFECTS


# ---------------------------------------------------------
# CONFIGURATION
# ---------------------------------------------------------

MODEL = os.getenv(
    "IMAGE_MODEL",
    "stable-diffusion-v1-5/stable-diffusion-v1-5"
)

DEFAULT_STEPS = int(os.getenv("IMAGE_STEPS", "15"))

MAX_PIXELS = int(
    os.getenv("IMAGE_MAX_PIXELS", str(512 * 512))
)

THREADS = int(os.getenv("IMAGE_THREADS", "0"))

MAX_WAITING = int(os.getenv("IMAGE_MAX_WAITING", "10"))

KEEP_SECONDS = int(os.getenv("IMAGE_KEEP_SECONDS", "3600"))

NEGATIVE_DEFAULT = (
    "blurry, low quality, worst quality, lowres, deformed, disfigured, "
    "bad anatomy, bad proportions, extra limbs, extra fingers, "
    "missing fingers, mutated hands, duplicate, cropped, out of frame, "
    "watermark, text, signature, jpeg artifacts"
)

# How strongly the picture follows the prompt. 7.5 keeps closer to what was asked than the old 7.0 without the
# burnt colours of higher values.
DEFAULT_GUIDANCE = float(os.getenv("IMAGE_GUIDANCE", "7.5"))

if MAX_PIXELS < 256 * 256:
    raise ValueError("IMAGE_MAX_PIXELS must be at least 65536.")

if MAX_WAITING < 1:
    raise ValueError("IMAGE_MAX_WAITING must be at least 1.")

if DEFAULT_STEPS < 4 or DEFAULT_STEPS > 50:
    raise ValueError("IMAGE_STEPS must be between 4 and 50.")


# ---------------------------------------------------------
# IMAGE MODES
# ---------------------------------------------------------

MODES = (
    "image",
    "sketch",
    "lineart",
    "pixel",
    "flat",
    "comic",
    "blueprint",
    "stencil",
)

# Words added after the subject for each mode. The picture is also finished by effects.EFFECTS[mode], which does
# what Stable Diffusion cannot do reliably alone (real pixel grids, solid colours, clean lines).
MODE_PREFIX = {
    "sketch": (
        "pencil sketch, hand-drawn graphite drawing "
        "on white paper, "
    ),
    "lineart": (
        "clean black line art, single weight outlines, "
        "white background, no shading, "
    ),
    "pixel": (
        "pixel art, 16-bit game sprite, limited colour palette, "
        "clear shapes, "
    ),
    "flat": (
        "flat vector illustration, solid colour shapes, "
        "clean edges, minimal shading, "
    ),
    "comic": (
        "comic book illustration, bold ink outlines, "
        "vivid colours, "
    ),
    "blueprint": (
        "technical drawing, precise clean lines, schematic, "
        "white background, no shading, "
    ),
    "stencil": (
        "bold silhouette, high contrast, simple shape, "
        "white background, "
    ),
}

MODE_NEGATIVE = {
    "sketch": (
        "colour, color, painting, photo, "
        "3d render, glossy"
    ),
    "lineart": (
        "colour, color, shading, gradient, "
        "grey fill, filled areas, photo, texture, blurry"
    ),
    "pixel": (
        "photo, realistic, blurry, smooth gradient, 3d render"
    ),
    "flat": (
        "photo, realistic, texture, noise, gradient, blurry"
    ),
    "comic": (
        "photo, realistic, blurry, 3d render"
    ),
    "blueprint": (
        "colour, color, painting, shading, gradient, photo, blurry"
    ),
    "stencil": (
        "colour, color, gradient, texture, grey, detailed background, photo"
    ),
}


# ---------------------------------------------------------
# LOGGER
# ---------------------------------------------------------

logging.basicConfig(level=logging.INFO)

log = logging.getLogger("image-engine")


# ---------------------------------------------------------
# GLOBAL STATE
# ---------------------------------------------------------

state = {
    "pipe": None,
}

# One generation at a time.
generation_lock = threading.Lock()

# Protects job information.
jobs_lock = threading.RLock()

# Job storage.
jobs: dict[str, dict] = {}

# FIFO job queue.
waiting: queue.Queue[str] = queue.Queue()

# Worker lifecycle.
worker_thread = None
stop_event = threading.Event()


# ---------------------------------------------------------
# CUSTOM EXCEPTION
# ---------------------------------------------------------

class Blocked(Exception):
    """Raised when the model safety checker blocks an image."""


# ---------------------------------------------------------
# PYDANTIC REQUEST MODEL
# ---------------------------------------------------------

class Job(BaseModel):

    prompt: str = Field(
        min_length=3,
        max_length=1000
    )

    negative_prompt: str = Field(
        default=NEGATIVE_DEFAULT,
        max_length=500
    )

    avoid: str = Field(
        default="",
        max_length=200
    )

    width: int = Field(
        default=512,
        ge=256,
        le=2048
    )

    height: int = Field(
        default=512,
        ge=256,
        le=2048
    )

    seed: int = Field(
        default=1,
        ge=1,
        le=2147483646
    )

    steps: int = Field(
        default=DEFAULT_STEPS,
        ge=4,
        le=50
    )

    guidance: float = Field(
        default=DEFAULT_GUIDANCE,
        ge=1.0,
        le=15.0
    )

    mode: Literal[MODES] = "image"


# ---------------------------------------------------------
# IMAGE DIMENSION CALCULATOR
# ---------------------------------------------------------

def fit(width: int, height: int) -> tuple[int, int]:
    """
    Calculate the actual image dimensions.

    Keeps the aspect ratio and limits total pixels.
    Both dimensions must be multiples of 8.
    """

    if width / height > 4 or height / width > 4:
        raise ValueError(
            "Image aspect ratio cannot exceed 4:1."
        )

    scale = min(
        1.0,
        (MAX_PIXELS / (width * height)) ** 0.5
    )

    new_width = max(
        256,
        int(width * scale) // 8 * 8
    )

    new_height = max(
        256,
        int(height * scale) // 8 * 8
    )

    if new_width * new_height > MAX_PIXELS:
        raise ValueError(
            "Requested dimensions exceed the configured pixel limit."
        )

    return new_width, new_height


# ---------------------------------------------------------
# LOAD STABLE DIFFUSION
# ---------------------------------------------------------

def load_pipeline() -> StableDiffusionPipeline:
    """
    Load Stable Diffusion once into CPU memory.
    """

    log.info("Loading Stable Diffusion model: %s", MODEL)

    if THREADS > 0:
        torch.set_num_threads(THREADS)

    pipe = StableDiffusionPipeline.from_pretrained(
        MODEL,
        torch_dtype=torch.float32,
        use_safetensors=True,
    )

    pipe.scheduler = DPMSolverMultistepScheduler.from_config(
        pipe.scheduler.config,
        algorithm_type="dpmsolver++",
        use_karras_sigmas=True,
    )

    pipe.set_progress_bar_config(disable=True)

    # Reduce RAM consumption.
    pipe.enable_attention_slicing()

    # CPU execution.
    pipe.to("cpu")

    log.info("Stable Diffusion model loaded successfully.")

    return pipe


# ---------------------------------------------------------
# IMAGE RENDERING
# ---------------------------------------------------------

def render(
    job: Job,
    on_step=None
) -> tuple[bytes, int, int]:
    """
    Generate one image.

    Returns:
        PNG bytes, width, height
    """

    pipe = state["pipe"]

    if pipe is None:
        raise RuntimeError("Image model is not loaded.")

    width, height = fit(
        job.width,
        job.height
    )

    generator = torch.Generator(
        device="cpu"
    ).manual_seed(job.seed)

    # The subject first: Stable Diffusion weighs the first words most, and reads only the first 77 tokens, so the
    # mode's own words go after it (those the prompt already says are not repeated)
    prompt = job.prompt.strip().rstrip(",")
    extra = [
        part.strip()
        for part in MODE_PREFIX.get(job.mode, "").split(",")
        if part.strip() and part.strip().lower() not in prompt.lower()
    ]
    if extra:
        prompt += ", " + ", ".join(extra)

    negative = job.negative_prompt

    if job.mode in MODE_NEGATIVE:
        negative += ", " + MODE_NEGATIVE[job.mode]

    if job.avoid.strip():
        negative += ", " + job.avoid.strip()

    def step_done(
        _pipe,
        step,
        _timestep,
        kwargs
    ):
        if on_step is not None:
            on_step(step + 1)

        return kwargs

    # Only one generation can use the pipeline at a time.
    with generation_lock:

        result = pipe(
            prompt=prompt,
            negative_prompt=negative,
            width=width,
            height=height,
            num_inference_steps=job.steps,
            guidance_scale=job.guidance,
            generator=generator,
            callback_on_step_end=step_done,
        )

    # Safety checker.
    detected = getattr(
        result,
        "nsfw_content_detected",
        None
    )

    if detected is not None and detected[0]:
        raise Blocked(
            "The engine blocked this picture. "
            "Describe it differently."
        )

    picture = result.images[0]

    # Finish the look of the selected mode (pixel grid, flat colours, line art, ...).
    effect = EFFECTS.get(job.mode)

    if effect is not None:
        picture = effect(picture).convert("RGB")

    # Convert image into PNG bytes.
    buffer = io.BytesIO()

    picture.save(
        buffer,
        format="PNG"
    )

    return buffer.getvalue(), width, height


# ---------------------------------------------------------
# JOB STATUS HELPERS
# ---------------------------------------------------------

def position(job_id: str) -> int:
    """
    Return the number of active jobs ahead of this job.
    """

    with jobs_lock:

        job = jobs.get(job_id)

        if job is None or job["status"] != "queued":
            return 0

        return sum(
            1
            for other_id, other in jobs.items()
            if other_id != job_id
            and other["status"] in ("queued", "running")
            and other["created"] < job["created"]
        )


def describe(job_id: str) -> dict:
    """
    Return public job information.
    """

    with jobs_lock:

        job = jobs.get(job_id)

        if job is None:
            raise HTTPException(
                status_code=404,
                detail="Job not found."
            )

        result = {
            "id": job_id,
            "status": job["status"],
            "step": job["step"],
            "steps": job["steps"],
            "width": job["width"],
            "height": job["height"],
            "error": job.get("error"),
            "seconds": round(
                time.time() - job["created"]
            ),
        }

        result["position"] = (
            position(job_id)
            if job["status"] == "queued"
            else 0
        )

        return result


# ---------------------------------------------------------
# CLEANUP OLD JOBS
# ---------------------------------------------------------

def prune() -> None:
    """
    Remove completed jobs after KEEP_SECONDS.
    """

    cutoff = time.time() - KEEP_SECONDS

    with jobs_lock:

        expired = [
            job_id
            for job_id, job in jobs.items()
            if job.get("finished")
            and job["finished"] < cutoff
        ]

        for job_id in expired:
            del jobs[job_id]

    if expired:
        log.info("Removed %s expired jobs.", len(expired))


# ---------------------------------------------------------
# BACKGROUND WORKER
# ---------------------------------------------------------

def worker() -> None:
    """
    Process image jobs sequentially.
    """

    log.info("Image worker started.")

    while not stop_event.is_set():

        try:
            job_id = waiting.get(timeout=1)

        except queue.Empty:
            continue

        try:

            with jobs_lock:

                job = jobs.get(job_id)

                if job is None:
                    continue

                job["status"] = "running"

                job["started"] = time.time()

            def on_step(
                n: int,
                current_job_id=job_id
            ):

                with jobs_lock:

                    current = jobs.get(
                        current_job_id
                    )

                    if current is not None:
                        current["step"] = n

            png, width, height = render(
                job["input"],
                on_step
            )

            with jobs_lock:

                current = jobs.get(job_id)

                if current is not None:

                    current.update(
                        status="done",
                        png=png,
                        width=width,
                        height=height,
                        step=current["steps"],
                    )

        except Blocked as error:

            with jobs_lock:

                current = jobs.get(job_id)

                if current is not None:

                    current.update(
                        status="failed",
                        error=str(error),
                    )

        except Exception:

            log.exception(
                "Image generation failed: %s",
                job_id
            )

            with jobs_lock:

                current = jobs.get(job_id)

                if current is not None:

                    current.update(
                        status="failed",
                        error=(
                            "The image engine could not "
                            "draw this picture. Please try again."
                        ),
                    )

        finally:

            with jobs_lock:

                current = jobs.get(job_id)

                if current is not None:
                    current["finished"] = time.time()

            waiting.task_done()


# ---------------------------------------------------------
# APPLICATION LIFESPAN
# ---------------------------------------------------------

@asynccontextmanager
async def lifespan(app: FastAPI):

    global worker_thread

    stop_event.clear()

    # Load the model once during startup.
    state["pipe"] = load_pipeline()

    # Start background worker.
    worker_thread = threading.Thread(
        target=worker,
        name="image-worker",
        daemon=True,
    )

    worker_thread.start()

    log.info("Image engine is ready.")

    yield

    # Graceful shutdown.
    log.info("Stopping image engine.")

    stop_event.set()

    if worker_thread is not None:
        worker_thread.join(timeout=5)

    state["pipe"] = None


# ---------------------------------------------------------
# FASTAPI APPLICATION
# ---------------------------------------------------------

app = FastAPI(
    title="Local Image Engine",
    description=(
        "CPU-based Stable Diffusion image generation service."
    ),
    version="1.0.0",
    lifespan=lifespan,
)


# ---------------------------------------------------------
# HEALTH CHECK
# ---------------------------------------------------------

@app.get("/health")
def health():

    with jobs_lock:

        active = sum(
            1
            for job in jobs.values()
            if job["status"] in ("queued", "running")
        )

    return {
        "ready": state["pipe"] is not None,
        "model": MODEL,
        "max_pixels": MAX_PIXELS,
        "steps": DEFAULT_STEPS,
        "modes": list(MODES),
        "waiting": active,
    }


# ---------------------------------------------------------
# SUBMIT IMAGE JOB
# ---------------------------------------------------------

@app.post("/jobs", status_code=202)
def submit(job: Job):

    if state["pipe"] is None:

        raise HTTPException(
            status_code=503,
            detail="The model is still loading. Try again later."
        )

    try:
        width, height = fit(
            job.width,
            job.height
        )

    except ValueError as error:

        raise HTTPException(
            status_code=422,
            detail=str(error)
        ) from error

    prune()

    with jobs_lock:

        queued_count = sum(
            1
            for current in jobs.values()
            if current["status"] == "queued"
        )

        if queued_count >= MAX_WAITING:

            return JSONResponse(
                status_code=429,
                content={
                    "detail": (
                        "Too many pictures are waiting. "
                        "Try again in a few minutes."
                    )
                }
            )

        job_id = uuid.uuid4().hex

        jobs[job_id] = {
            "input": job,
            "status": "queued",
            "step": 0,
            "steps": job.steps,
            "width": width,
            "height": height,
            "created": time.time(),
            "started": None,
            "finished": None,
        }

    waiting.put(job_id)

    return describe(job_id)


# ---------------------------------------------------------
# GET JOB STATUS
# ---------------------------------------------------------

@app.get("/jobs/{job_id}")
def job_status(job_id: str):

    return describe(job_id)


# ---------------------------------------------------------
# GET GENERATED IMAGE
# ---------------------------------------------------------

@app.get("/jobs/{job_id}/image")
def job_image(job_id: str):

    with jobs_lock:

        job = jobs.get(job_id)

        if job is None:

            raise HTTPException(
                status_code=404,
                detail="Job not found."
            )

        if job["status"] == "failed":

            raise HTTPException(
                status_code=422,
                detail=job.get("error", "Image generation failed.")
            )

        if job["status"] != "done":

            raise HTTPException(
                status_code=409,
                detail="The picture is not ready yet."
            )

        png = job["png"]

        width = job["width"]

        height = job["height"]

    return Response(
        content=png,
        media_type="image/png",
        headers={
            "X-Width": str(width),
            "X-Height": str(height),
            "Cache-Control": "no-store",
        },
    )


# ---------------------------------------------------------
# SYNCHRONOUS IMAGE GENERATION
# ---------------------------------------------------------

@app.post("/generate")
def generate(job: Job):
    """
    Generate one image in a single HTTP request.

    This endpoint waits until the pipeline is available.
    """

    if state["pipe"] is None:

        raise HTTPException(
            status_code=503,
            detail="The model is still loading. Try again later."
        )

    try:

        png, width, height = render(job)

    except ValueError as error:

        raise HTTPException(
            status_code=422,
            detail=str(error)
        ) from error

    except Blocked as error:

        raise HTTPException(
            status_code=422,
            detail=str(error)
        ) from error

    except Exception as error:

        log.exception("Synchronous image generation failed.")

        raise HTTPException(
            status_code=500,
            detail="Image generation failed. Please try again."
        ) from error

    return Response(
        content=png,
        media_type="image/png",
        headers={
            "X-Width": str(width),
            "X-Height": str(height),
            "Cache-Control": "no-store",
        },
    )
