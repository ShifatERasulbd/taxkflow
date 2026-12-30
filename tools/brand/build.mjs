/**
 * Makes every TaxkFlow logo file from the mark below: run `node tools/brand/build.mjs` from the project folder.
 * It uses Chrome through puppeteer-core from tools/marketing-video (npm install there first), to measure the name
 * and to draw the PNGs. See README.md here for what each file is for.
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..', '..');
const brand = join(root, 'public', 'images', 'brand');
const require = createRequire(join(root, 'tools', 'marketing-video', 'package.json'));
const puppeteer = require('puppeteer-core');

const chrome = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const font = readFileSync(join(here, 'instrument-sans-700.woff2')).toString('base64');

/*
 * The mark: a violet tile with one white stroke, a wave ("flow") that runs into a tick ("task done").
 * stroke: the line's width out of 64 (thicker for the smallest icons); bleed: a square tile with no rounding
 * (for icons the system rounds itself, like Apple's).
 */
const mark = ({ stroke = 6, bleed = false, size } = {}) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"${size ? ` width="${size}" height="${size}"` : ''}>
  <title>TaxkFlow</title>
  <defs>
    <linearGradient id="tf-tile" x1="0" y1="0" x2="64" y2="64" gradientUnits="userSpaceOnUse">
      <stop offset="0" stop-color="#8b5cf6"/><stop offset=".55" stop-color="#6d28d9"/><stop offset="1" stop-color="#4338ca"/>
    </linearGradient>
    <radialGradient id="tf-shine" cx="13" cy="6" r="58" gradientUnits="userSpaceOnUse">
      <stop offset="0" stop-color="#fff" stop-opacity=".38"/><stop offset=".6" stop-color="#fff" stop-opacity="0"/>
    </radialGradient>
  </defs>
  <rect width="64" height="64" rx="${bleed ? 0 : 18}" fill="url(#tf-tile)"/>
  <rect width="64" height="64" rx="${bleed ? 0 : 18}" fill="url(#tf-shine)"/>
  ${bleed ? '' : '<rect x=".75" y=".75" width="62.5" height="62.5" rx="17.25" fill="none" stroke="#fff" stroke-opacity=".16" stroke-width="1.5"/>'}
  <path d="M11.5 35C16.5 30 21.5 30.5 26 35L32.5 41.5 52.5 22.5" fill="none" stroke="#fff" stroke-width="${stroke}" stroke-linecap="round" stroke-linejoin="round"/>
</svg>`;

// The name beside the mark: "Taxk" plain, "Flow" in a gradient. dark: for dark backgrounds.
const colours = {
    light: { task: '#0f0a2e', from: '#7c3aed', to: '#c026d3' },
    dark: { task: '#ffffff', from: '#c4b5fd', to: '#f0abfc' },
};

const browser = await puppeteer.launch({ executablePath: chrome, headless: true });
const page = await browser.newPage();

/* The full logo, mark and name, as one SVG with the font inside it, so it looks the same wherever it is opened.
 * Chrome measures the name, so the gradient covers "Flow" exactly and the picture is as wide as the logo. */
async function lockup(tone) {
    const size = 40; // font size, on the mark's 64-high grid
    const x = 80; // where the name starts: the mark, then a gap of 16
    const { task, from, to } = colours[tone];
    await page.setContent(`<style>@font-face { font-family: TF; src: url(data:font/woff2;base64,${font}) format('woff2'); font-weight: 700; }</style>
        <svg xmlns="http://www.w3.org/2000/svg" width="600" height="64"><text id="t" x="${x}" font-family="TF" font-weight="700" font-size="${size}" letter-spacing="-0.8"><tspan id="a">Taxk</tspan><tspan id="b">Flow</tspan></text></svg>
        <canvas id="c"></canvas>`);
    const m = await page.evaluate(async (size) => {
        await document.fonts.load(`700 ${size}px TF`);
        await document.fonts.ready;
        const ctx = document.getElementById('c').getContext('2d');
        ctx.font = `700 ${size}px TF`;
        const ink = ctx.measureText('TaxkFlow');
        return {
            task: document.getElementById('a').getComputedTextLength(),
            flow: document.getElementById('b').getComputedTextLength(),
            ascent: ink.actualBoundingBoxAscent,
            descent: ink.actualBoundingBoxDescent,
        };
    }, size);
    const baseline = (32 + (m.ascent - m.descent) / 2).toFixed(2); // the letters centred on the mark
    const flowStart = (x + m.task).toFixed(2);
    const flowEnd = (x + m.task + m.flow).toFixed(2);
    const width = Math.ceil(x + m.task + m.flow + 2);
    const markInner = mark().replace(/^<svg[^>]*>\s*<title>TaxkFlow<\/title>/, '').replace(/<\/svg>$/, '');

    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} 64" width="${width * 2}" height="128">
  <title>TaxkFlow</title>
  <style>@font-face { font-family: 'TaxkFlow Sans'; src: url(data:font/woff2;base64,${font}) format('woff2'); font-weight: 700; }</style>
  <defs><linearGradient id="tf-name" x1="${flowStart}" y1="0" x2="${flowEnd}" y2="0" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="${from}"/><stop offset="1" stop-color="${to}"/></linearGradient></defs>
  ${markInner.trim()}
  <text x="${x}" y="${baseline}" font-family="'TaxkFlow Sans', 'Instrument Sans', Arial, sans-serif" font-weight="700" font-size="${size}" letter-spacing="-0.8"><tspan fill="${task}">Taxk</tspan><tspan fill="url(#tf-name)">Flow</tspan></text>
</svg>`;
}

// An SVG drawn to a PNG of the given size, with a see-through background
async function png(svg, width, height = width) {
    await page.setViewport({ width, height, deviceScaleFactor: 1 });
    await page.setContent(`<style>html, body { margin: 0; background: transparent; } svg { display: block; width: ${width}px; height: ${height}px; }</style>${svg}`);
    await page.evaluate(() => document.fonts.ready);
    return page.screenshot({ omitBackground: true, clip: { x: 0, y: 0, width, height } });
}

// A .ico file holding PNGs (every current browser and Windows reads PNG inside .ico)
function ico(images) {
    const header = Buffer.alloc(6 + images.length * 16);
    header.writeUInt16LE(0, 0);
    header.writeUInt16LE(1, 2); // icon
    header.writeUInt16LE(images.length, 4);
    let offset = header.length;
    images.forEach(({ size, data }, i) => {
        const entry = 6 + i * 16;
        header.writeUInt8(size >= 256 ? 0 : size, entry);
        header.writeUInt8(size >= 256 ? 0 : size, entry + 1);
        header.writeUInt16LE(1, entry + 4); // colour planes
        header.writeUInt16LE(32, entry + 6); // bits per pixel
        header.writeUInt32LE(data.length, entry + 8);
        header.writeUInt32LE(offset, entry + 12);
        offset += data.length;
    });
    return Buffer.concat([header, ...images.map((image) => image.data)]);
}

mkdirSync(brand, { recursive: true });
const write = (path, data) => {
    writeFileSync(path, data);
    console.log('wrote', path.slice(root.length + 1).replaceAll('\\', '/'));
};

write(join(brand, 'taxkflow-mark.svg'), mark());
write(join(root, 'public', 'favicon.svg'), mark({ stroke: 7 }));

const light = await lockup('light');
const dark = await lockup('dark');
write(join(brand, 'taxkflow-logo.svg'), light);
write(join(brand, 'taxkflow-logo-white.svg'), dark);

const lockupWidth = Number(light.match(/viewBox="0 0 (\d+) 64"/)[1]);
write(join(brand, 'taxkflow-logo.png'), await png(light, lockupWidth * 2, 128)); // 2x: crisp in emails at up to 64 high
write(join(brand, 'taxkflow-logo-white.png'), await png(dark, lockupWidth * 2, 128));
write(join(brand, 'taxkflow-icon-512.png'), await png(mark({ size: 512 }), 512));
write(join(root, 'public', 'apple-touch-icon.png'), await png(mark({ bleed: true, size: 180 }), 180));
const icons = [];
for (const size of [16, 32, 48]) icons.push({ size, data: await png(mark({ stroke: size <= 32 ? 7.5 : 6.5, size }), size) }); // one page: one at a time
write(join(root, 'public', 'favicon.ico'), ico(icons));

await browser.close();
