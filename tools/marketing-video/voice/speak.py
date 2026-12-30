"""
Speaks the tour video's voice-over (narration.json) with Kokoro, a neural text-to-speech model that runs on this
computer (https://github.com/thewh1teagle/kokoro-onnx, model and voices Apache-2.0).

Writes one WAV per line (24 kHz, mono, 16-bit) to out/, and out/lines.json with each line's length in seconds,
which render.mjs uses to time the picture and the captions.

    .venv/Scripts/python.exe -I speak.py                     every line
    .venv/Scripts/python.exe -I speak.py --voice am_michael  try another voice (see VOICES in the kokoro docs)

Setup (once): python -m venv .venv, then .venv/Scripts/python.exe -m pip install kokoro-onnx, and put
kokoro-v1.0.onnx and voices-v1.0.bin from the kokoro-onnx "model-files-v1.0" release in models/.
"""
import argparse
import json
import pathlib
import wave

import numpy as np
from kokoro_onnx import Kokoro

HERE = pathlib.Path(__file__).resolve().parent


def trim(samples: np.ndarray, rate: int, threshold: float = 0.01, pad: float = 0.04) -> np.ndarray:
    """Cuts the near-silence the model leaves at both ends, keeping a short pad, so the timing is exact."""
    loud = np.flatnonzero(np.abs(samples) > threshold)
    if loud.size == 0:
        return samples
    keep = int(pad * rate)
    return samples[max(0, loud[0] - keep): min(samples.size, loud[-1] + keep)]


def write_wav(path: pathlib.Path, samples: np.ndarray, rate: int) -> None:
    pcm = (np.clip(samples, -1.0, 1.0) * 32767).astype("<i2")
    with wave.open(str(path), "wb") as out:
        out.setnchannels(1)
        out.setsampwidth(2)
        out.setframerate(rate)
        out.writeframes(pcm.tobytes())


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--models", type=pathlib.Path, default=HERE / "models")
    parser.add_argument("--voice", help="overrides narration.json's voice")
    parser.add_argument("--speed", type=float, help="overrides narration.json's speed")
    args = parser.parse_args()

    script = json.loads((HERE / "narration.json").read_text(encoding="utf-8"))
    voice = args.voice or script["voice"]
    speed = args.speed or script.get("speed", 1.0)

    kokoro = Kokoro(str(args.models / "kokoro-v1.0.onnx"), str(args.models / "voices-v1.0.bin"))
    out_dir = HERE / "out"
    out_dir.mkdir(exist_ok=True)
    for old in out_dir.glob("line-*.wav"):
        old.unlink()

    lengths = []
    for number, line in enumerate(script["lines"], start=1):
        samples, rate = kokoro.create(line.get("say", line["text"]), voice=voice, speed=speed, lang="en-us")
        samples = trim(np.asarray(samples, dtype=np.float32), rate)
        name = f"line-{number:02d}.wav"
        write_wav(out_dir / name, samples, rate)
        lengths.append({"file": name, "seconds": round(samples.size / rate, 3), "rate": rate})
        print(f"{name}  {samples.size / rate:5.2f}s  {line['text']}")

    (out_dir / "lines.json").write_text(json.dumps({"voice": voice, "speed": speed, "lines": lengths}, indent=2), encoding="utf-8")


if __name__ == "__main__":
    main()
