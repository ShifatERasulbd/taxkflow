# Local image engine

Makes pictures on this server from a text prompt, with Stable Diffusion 1.5 running on the CPU. Nothing is sent to an
outside service once the model is downloaded.

## Install (once)

Needs Python 3.10 or newer, about 6 GB of free disk space, and 8 GB of RAM or more.

```bash
cd image-engine
python3 -m venv .venv
. .venv/bin/activate
pip install torch --index-url https://download.pytorch.org/whl/cpu
pip install -r requirements.txt
```

The first start downloads the model (about 4 GB) from Hugging Face. To run on a server with no internet access after
setup, download the model on another machine, copy the folder over, and set `IMAGE_MODEL=/path/to/that/folder`.

## Run

```bash
uvicorn server:app --host 127.0.0.1 --port 8100
```

On Windows, `php artisan serve` starts it for you (with Ollama) when it is not running, and a picture request that finds
it down starts it too (`App\Services\LocalEngines`; `IMAGE_ENGINE_AUTOSTART=false` turns both off). It keeps running
after the server stops. To start it by hand, double-click `start-image-engine.bat` (it uses the `.venv` next to it), or better, `tools/start-engines.bat`:
it starts this engine and Ollama hidden, with logs in `storage/logs/`. `tools/start-engines.bat -Install` also starts
them at every sign-in and restarts one that stops (`-Status` shows what runs, `-Uninstall` undoes it).

Keep it running (a systemd service is the usual way). Check it with:

```bash
curl http://127.0.0.1:8100/health        # {"ready": true, ...} once the model has loaded
```

Test one picture:

```bash
curl -X POST http://127.0.0.1:8100/generate -H 'Content-Type: application/json' \
  -d '{"prompt":"a red bicycle leaning on a stone wall, morning light","width":512,"height":512,"seed":7}' \
  -o test.png
```

## How Laravel uses it

A picture takes minutes on a CPU, longer than a web request may wait (PHP stops at `max_execution_time`, and
`php artisan serve` answers one request at a time), so the AI Assistant chat hands in a job and asks how far it got:

| Call | Answer |
|---|---|
| `POST /jobs` `{prompt, width, height, seed, avoid?}` | `202 {id, status: "queued", position, width, height, steps}`; `429` when too many wait |
| `GET /jobs/{id}` | `{status: queued, running, done or failed, step, steps, position, error}`; `404` after a restart |
| `GET /jobs/{id}/image` | the PNG, once `status` is `done` |

The chat shows "Drawing… step 7 of 15" and the picture when it is done (`AssistantImageMaker::check`, polled by the
page through `GET /api/ai/images/{id}`). Pictures are drawn one at a time; finished jobs are forgotten after an hour.
Restarting the engine loses the jobs in line: those pictures fail with "the image engine was restarted".

## Settings (environment variables)

| Variable | Default | Meaning |
|---|---|---|
| `IMAGE_MODEL` | `stable-diffusion-v1-5/stable-diffusion-v1-5` | Hugging Face model id, or a local folder |
| `IMAGE_STEPS` | `15` | Denoising steps (DPM-Solver++ sampler): fewer is faster and rougher |
| `IMAGE_MAX_PIXELS` | `262144` (512 × 512) | Largest picture made: the size the model was trained at; bigger is slower and often repeats the subject |
| `IMAGE_THREADS` | `0` | CPU threads for PyTorch (0 = automatic) |
| `IMAGE_MAX_WAITING` | `10` | Jobs that may wait in line before new ones are refused |
| `IMAGE_KEEP_SECONDS` | `3600` | How long a finished job's picture is kept for Laravel to fetch |

## Expected speed (estimate, not measured here)

On a typical 4 to 8 core server, a 512 × 512 picture with 20 steps takes roughly one to three minutes. The first picture
after a start is slower, because the model is loaded into memory then. Pictures are made one at a time.

## Licence

Stable Diffusion 1.5 is released under the CreativeML OpenRAIL-M licence, which allows commercial use with use
restrictions. Read the model card on Hugging Face before you publish what it makes.
