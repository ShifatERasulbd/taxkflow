# Tour video

The tour video at the top of the website, under the hero (`resources/views/landing.blade.php`, `#tour`): a dark,
full-width video with a voice-over.

| File | What it is |
| --- | --- |
| `video.html` | The picture: eight scenes drawn in HTML and CSS. Every motion is a CSS animation whose delay is its time on the page's timeline. |
| `voice/narration.json` | The voice-over: one line per scene, when it starts, and where the picture may hold still for it. |
| `voice/speak.py` | Speaks the lines with Kokoro, a neural text-to-speech model that runs on this computer (Apache-2.0), into `voice/out/`. |
| `render.mjs` | Times the picture to the voice, steps through `video.html` in headless Microsoft Edge frame by frame, and encodes the frames and the voice with ffmpeg. |

It writes to `public/videos/`:

- `task-manager-tour.mp4`: H.264 1920×1080 30 fps, with the voice-over (AAC, evened out to -16 LUFS)
- `task-manager-tour-poster.jpg`: the frame shown before it plays
- `task-manager-tour.en.vtt`: captions of the voice-over

## Changing the video

```sh
cd tools/marketing-video
voice/.venv/Scripts/python.exe -I voice/speak.py   # after changing a line in voice/narration.json (~20 s)
node render.mjs --preview 5,12.5,18,27             # still frames at those seconds, in preview/, to check a change
node render.mjs                                    # the video, its poster and captions (a few minutes)
```

When a line is longer than the time until the next one, `render.mjs` holds the picture still at that line's
`hold_at` for the difference (the background and the progress bar keep moving), so the video grows to fit the
voice. It prints the video's length and the chapter times: copy those into `$tourChapters` in `landing.blade.php`,
which the chapter buttons under the video jump to.

To try another voice, set `"voice"` in `narration.json` (for example `af_bella`, `am_michael` or `bf_emma`; the list
is in the Kokoro docs), or its `"speed"`.

## Setting it up on another computer

- Microsoft Edge (or set `EDGE_PATH` to Chrome).
- `npm install` in the project root (the icons come from the app's own `lucide-react`; to use a new icon in
  `video.html`, add its name to `ICON_NAMES` in `render.mjs`), then `npm install` here: approve ffmpeg-static's install
  script, which downloads ffmpeg.
- The voice: Python 3.12, then

  ```sh
  python -m venv voice/.venv
  voice/.venv/Scripts/python.exe -m pip install kokoro-onnx
  ```

  and put `kokoro-v1.0.onnx` and `voices-v1.0.bin` from the kokoro-onnx release "model-files-v1.0"
  (github.com/thewh1teagle/kokoro-onnx/releases) in `voice/models/`. Without `voice/out/`, the video renders silent.

## Playing it on the site

The PHP built-in server (`php artisan serve`) can't send part of a file, so there the video can't skip ahead and the
chapter buttons jump to the start. Apache and Nginx can; test on those.

The people, companies and tasks in the video are made up.
