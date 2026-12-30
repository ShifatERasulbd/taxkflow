# TaxkFlow logo

The mark is a violet tile with one white stroke: a wave ("flow") that runs into a tick ("task done").
The name is "Taxk" plain and "Flow" in a violet-to-pink gradient, in Instrument Sans Bold (the site's font).

`build.mjs` holds the mark and makes every logo file from it. After changing it, run from the project folder:

```
node tools/brand/build.mjs
```

It needs Chrome and puppeteer-core, which `tools/marketing-video` installs (`npm install` there).
`instrument-sans-700.woff2` is the font it puts inside the full logo (SIL Open Font License).

## What it makes

| File | What for |
| --- | --- |
| `public/images/brand/taxkflow-mark.svg` | The mark alone. Used by the website (`<x-brand>`) and the React app (`components/brand.jsx`). |
| `public/images/brand/taxkflow-logo.svg` | Mark and name, for light backgrounds. The font is inside, so it looks the same anywhere. |
| `public/images/brand/taxkflow-logo-white.svg` | The same for dark backgrounds. |
| `public/images/brand/taxkflow-logo.png`, `-white.png` | The full logo as a picture (2x, 128 high). The account email shows `taxkflow-logo.png`. |
| `public/images/brand/taxkflow-icon-512.png` | A big app icon; the website's share picture (`og:image`). |
| `public/favicon.svg`, `public/favicon.ico` | The browser tab icon (16, 32 and 48 px in the .ico, with a thicker stroke). |
| `public/apple-touch-icon.png` | iPhone/iPad home-screen icon: square, as iOS rounds it itself. |

In the pages the name is written as text next to `taxkflow-mark.svg` (not the PNG), so it stays sharp and can be read
by screen readers; the app's name itself is `APP_NAME` in `.env`.
