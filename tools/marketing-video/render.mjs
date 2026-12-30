/**
 * Renders video.html and its voice-over into the website's tour video:
 *   public/videos/task-manager-tour.mp4         H.264 1920×1080 30 fps, with the voice-over (AAC)
 *   public/videos/task-manager-tour-poster.jpg  the frame shown before it plays
 *   public/videos/task-manager-tour.en.vtt      captions of the voice-over
 *
 * It opens the page in headless Microsoft Edge (puppeteer-core), moves it to each frame's time with
 * window.__render(t), screenshots it, and pipes the frames into ffmpeg (ffmpeg-static).
 *
 * The voice-over comes from voice/ (narration.json, spoken by voice/speak.py into voice/out/). Each line starts at
 * its "at" second of video.html's timeline; when a line is longer than the time before the next one, the picture
 * holds still at its "hold_at" second for the difference (only the background and the progress bar keep moving).
 * Without voice/out/lines.json the video is rendered silent, on video.html's own timeline.
 *
 *   npm install                      once (approve ffmpeg-static's install script: it downloads ffmpeg)
 *   node render.mjs                  the video, its poster and captions
 *   node render.mjs --preview 2,18   only still frames at those seconds (of the final video), in preview/
 *
 * EDGE_PATH overrides where Edge (or Chrome) is installed.
 */
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import ffmpegPath from 'ffmpeg-static';
import puppeteer from 'puppeteer-core';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const outDir = path.join(root, 'public', 'videos');
const NAME = 'task-manager-tour';
const FPS = 30;
const WIDTH = 1920;
const HEIGHT = 1080;
const POSTER_AT = 18.0; // seconds of video.html's timeline: the task board, mid-way through a card's journey
const EDGE = process.env.EDGE_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const BROWSERS = Number(process.env.BROWSERS) || 3; // how many draw frames side by side (each takes a few hundred MB of memory)
const LINE_GAP = 0.45; // seconds of quiet between two lines of the voice-over
const END_QUIET = 0.8; // seconds after the last line before the video ends
// Where landing.blade.php's $tourChapters start (just before each scene's line) and where the last one ends (the
// outro), in video.html's timeline; render.mjs prints them in the final video's seconds
const CHAPTERS = [3.8, 9.1, 14.3, 20.5, 25.6, 30.5, 33.9];

/**
 * The voice-over and the holds it needs: each line's start and length, and where the picture waits for it.
 * Returns null without a spoken voice-over.
 */
function loadVoice(baseDuration) {
    const voiceDir = path.join(here, 'voice');
    const spokenFile = path.join(voiceDir, 'out', 'lines.json');
    if (!fs.existsSync(spokenFile)) return null;
    const script = JSON.parse(fs.readFileSync(path.join(voiceDir, 'narration.json'), 'utf8'));
    const spoken = JSON.parse(fs.readFileSync(spokenFile, 'utf8'));
    if (spoken.lines.length !== script.lines.length) throw new Error('voice/out is out of date: run voice/speak.py');

    const lines = script.lines.map((line, i) => ({ ...line, ...spoken.lines[i], file: path.join(voiceDir, 'out', spoken.lines[i].file) }));
    const holds = lines.map((line, i) => {
        const next = i + 1 < lines.length ? lines[i + 1].at - LINE_GAP : baseDuration - END_QUIET;
        return { at: line.hold_at, extra: Math.max(0, +(line.at + line.seconds - next).toFixed(3)) };
    }).filter((hold) => hold.extra > 0);
    return { lines, holds };
}

/** A second of video.html's timeline → the same moment in the video, once the holds are in. */
const toVideo = (holds, base) => base + holds.filter((hold) => hold.at < base).reduce((sum, hold) => sum + hold.extra, 0);

/** Reads a 16-bit mono WAV that voice/speak.py wrote. */
function readWav(file) {
    const data = fs.readFileSync(file);
    let offset = 12;
    let rate = 24000;
    while (offset < data.length) {
        const id = data.toString('ascii', offset, offset + 4);
        const size = data.readUInt32LE(offset + 4);
        if (id === 'fmt ') rate = data.readUInt32LE(offset + 12);
        if (id === 'data') return { rate, samples: new Int16Array(data.buffer.slice(data.byteOffset + offset + 8, data.byteOffset + offset + 8 + size)) };
        offset += 8 + size;
    }
    throw new Error(`No audio in ${file}`);
}

/** Lays every line at its time on one track as long as the video, and writes it as a WAV. */
function writeVoiceTrack(voice, duration, file) {
    const clips = voice.lines.map((line) => ({ ...readWav(line.file), start: toVideo(voice.holds, line.at) }));
    const rate = clips[0].rate;
    const track = new Int16Array(Math.ceil(duration * rate));
    for (const clip of clips) track.set(clip.samples.subarray(0, track.length - Math.round(clip.start * rate)), Math.round(clip.start * rate));

    const header = Buffer.alloc(44);
    header.write('RIFF', 0); header.writeUInt32LE(36 + track.byteLength, 4); header.write('WAVE', 8);
    header.write('fmt ', 12); header.writeUInt32LE(16, 16); header.writeUInt16LE(1, 20); header.writeUInt16LE(1, 22);
    header.writeUInt32LE(rate, 24); header.writeUInt32LE(rate * 2, 28); header.writeUInt16LE(2, 32); header.writeUInt16LE(16, 34);
    header.write('data', 36); header.writeUInt32LE(track.byteLength, 40);
    fs.writeFileSync(file, Buffer.concat([header, Buffer.from(track.buffer)]));
}

/** The voice-over as WebVTT captions. */
function writeCaptions(voice, file) {
    const stamp = (s) => new Date(Math.round(s * 1000)).toISOString().slice(11, 23);
    const cues = voice.lines.map((line, i) => {
        const start = toVideo(voice.holds, line.at);
        return `${i + 1}\n${stamp(start)} --> ${stamp(start + line.seconds)}\n${line.text}`;
    });
    fs.writeFileSync(file, `WEBVTT\n\n${cues.join('\n\n')}\n`);
}

// The Lucide icons video.html uses, taken from the app's own lucide-react so they match the site
const ICON_NAMES = [
    'user', 'mail', 'building-2', 'lock', 'arrow-right', 'shield-check', 'user-plus', 'timer', 'send', 'circle-check',
    'check', 'minus', 'messages-square', 'wand-sparkles', 'users', 'layers', 'sparkles', 'list-checks',
];

async function loadIcons() {
    const icons = {};
    for (const name of ICON_NAMES) {
        const file = path.join(root, 'node_modules', 'lucide-react', 'dist', 'esm', 'icons', `${name}.js`);
        const { __iconNode } = await import(pathToFileURL(file).href);
        icons[name] = __iconNode.map(([tag, attrs]) => [tag, Object.fromEntries(Object.entries(attrs).filter(([key]) => key !== 'key'))]);
    }
    return icons;
}

const previewArg = process.argv.indexOf('--preview');
const previewTimes = previewArg > -1 ? (process.argv[previewArg + 1] || '').split(',').filter(Boolean).map(Number) : null;

const browsers = [];
const launch = async () => {
    const browser = await puppeteer.launch({
        executablePath: EDGE,
        headless: true,
        args: ['--hide-scrollbars', '--force-device-scale-factor=1', '--no-first-run', '--disable-gpu'],
        defaultViewport: { width: WIDTH, height: HEIGHT, deviceScaleFactor: 1 },
    });
    browsers.push(browser);
    return browser;
};

try {
    const icons = await loadIcons();
    const baseDuration = Number(/data-duration="([\d.]+)"/.exec(fs.readFileSync(path.join(here, 'video.html'), 'utf8'))[1]);
    const voice = loadVoice(baseDuration);
    const holds = voice ? voice.holds : [];
    const duration = +(baseDuration + holds.reduce((sum, hold) => sum + hold.extra, 0)).toFixed(3);
    console.log(`${duration}s${holds.length ? `, holding at ${holds.map((h) => `${h.at}s +${h.extra}s`).join(', ')}` : ''}`);
    console.log(`chapters (landing.blade.php $tourChapters): ${CHAPTERS.map((t) => toVideo(holds, t).toFixed(1)).join(', ')}`);

    const openPage = async () => {
        const page = await (await launch()).newPage();
        await page.evaluateOnNewDocument((shapes, timing) => { window.__ICONS = shapes; window.__TIMING = timing; }, icons, { holds, duration });
        await page.goto(pathToFileURL(path.join(here, 'video.html')).href, { waitUntil: 'networkidle0' });
        await page.evaluate(() => document.fonts.ready);
        return page;
    };
    const pages = await Promise.all(Array.from({ length: previewTimes ? 1 : BROWSERS }, openPage));
    const page = pages[0];

    const renderAt = (t, on = page) => on.evaluate((time) => new Promise((resolve) => {
        window.__render(time);
        requestAnimationFrame(() => resolve());
    }), t);

    if (previewTimes) {
        const previewDir = path.join(here, 'preview');
        fs.mkdirSync(previewDir, { recursive: true });
        for (const t of previewTimes) {
            await renderAt(t);
            await page.screenshot({ path: path.join(previewDir, `frame-${t.toFixed(1)}s.png`) });
            console.log(`preview/frame-${t.toFixed(1)}s.png`);
        }
    } else {
        const frames = Math.round(duration * FPS);
        fs.mkdirSync(outDir, { recursive: true });
        const videoFile = path.join(outDir, `${NAME}.mp4`);

        // The voice-over: one track, evened out to a steady loudness (-16 LUFS, the usual level for the web)
        const audio = [];
        if (voice) {
            const track = path.join(here, 'voice', 'out', 'narration.wav');
            writeVoiceTrack(voice, duration, track);
            writeCaptions(voice, path.join(outDir, `${NAME}.en.vtt`));
            audio.push('-i', track, '-map', '0:v', '-map', '1:a', '-af', 'loudnorm=I=-16:TP=-1.5:LRA=11',
                '-c:a', 'aac', '-b:a', '160k', '-ar', '48000', '-ac', '2', '-shortest');
        } else {
            fs.rmSync(path.join(outDir, `${NAME}.en.vtt`), { force: true });
        }

        const ffmpeg = spawn(ffmpegPath, [
            '-y', '-hide_banner', '-loglevel', 'error',
            '-f', 'image2pipe', '-framerate', String(FPS), '-i', '-',
            ...audio,
            '-c:v', 'libx264', '-preset', 'slow', '-tune', 'animation', '-crf', '21',
            '-pix_fmt', 'yuv420p', '-movflags', '+faststart',
            videoFile,
        ], { stdio: ['pipe', 'inherit', 'inherit'] });
        const encoded = new Promise((resolve, reject) => {
            ffmpeg.on('error', reject);
            ffmpeg.on('close', (code) => (code === 0 ? resolve() : reject(new Error(`ffmpeg exited with ${code}`))));
        });

        const started = Date.now();
        for (let i = 0; i < frames; i += pages.length) {
            // The next few frames, one per browser, handed to ffmpeg in order
            const pngs = await Promise.all(pages.slice(0, frames - i).map(async (tab, k) => {
                await renderAt((i + k) / FPS, tab);
                return tab.screenshot({ type: 'png', optimizeForSpeed: true });
            }));
            for (const png of pngs) {
                if (!ffmpeg.stdin.write(png)) await new Promise((resolve) => ffmpeg.stdin.once('drain', resolve));
            }
            if (i % (FPS * 5) === 0) console.log(`frame ${i}/${frames}`);
        }
        ffmpeg.stdin.end();
        await encoded;
        console.log(`${path.relative(root, videoFile)}: ${frames} frames in ${Math.round((Date.now() - started) / 1000)}s`);

        await renderAt(toVideo(holds, POSTER_AT));
        const posterFile = path.join(outDir, `${NAME}-poster.jpg`);
        await page.screenshot({ path: posterFile, type: 'jpeg', quality: 86 });
        console.log(path.relative(root, posterFile));
    }
} finally {
    await Promise.all(browsers.map((browser) => browser.close()));
}
