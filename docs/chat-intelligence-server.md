# Chat Intelligence on the server

Chat → ✨ Intelligence writes messages with an AI model that runs on **your own machine** (Ollama + Llama 3.2 3B).
No text is sent to an AI company. Without the model the app still works, with its basic rule-based writer
(the panel then shows **Basic writer** instead of **On-device AI**).

The AI is not inside the project files: after uploading the app, set it up once with one of the two ways below.

## 1. Which kind of server do you have?

| You have… | It is… |
|---|---|
| A control panel such as **cPanel**, Plesk or hPanel, and no "root" login | **Shared hosting** → section 3 |
| An IP address with a **root / administrator** login (SSH or Remote Desktop), e.g. DigitalOcean, Contabo, Hetzner, AWS | **VPS / dedicated** → section 2 |

Not sure? Ask the hosting company: *"Is my plan shared hosting or a VPS? Can I install software with root/sudo?"*

## 2. VPS or dedicated server (the AI runs on the same server)

Needs at least **4 CPU cores, 8 GB RAM and 3 GB free disk**. No graphics card needed.

```sh
# Linux (Ubuntu, Debian, …)
curl -fsSL https://ollama.com/install.sh | sh
# Windows Server: winget install Ollama.Ollama

cd /path/to/task-manager
php artisan intelligence:setup      # downloads the model (~2 GB) and writes a test message
```

Nothing to change in `.env`: the app looks for Ollama on the same server (`http://127.0.0.1:11434`).
Ollama only listens on `127.0.0.1`; keep it that way (it has no password).

## 3. Shared hosting (the AI runs on another machine of yours)

Shared hosting can't run Ollama, so the AI runs on a machine you control, for example **the office PC** (free, but it
must stay switched on) or a **small VPS** just for the AI (4 cores / 8 GB). The website reaches it over HTTPS, through
the password-protected gateway in `tools/ai-gateway/`.

On the **AI machine**:

1. Install Ollama and the model: `winget install Ollama.Ollama` (Linux: `curl -fsSL https://ollama.com/install.sh | sh`),
   then `ollama pull llama3.2:3b`.
2. Copy the `tools/ai-gateway` folder to it and start the gateway: double-click `start-gateway.bat`
   (Linux: `sh start-gateway.sh`). The first start prints a line like `LOCAL_AI_TOKEN=4f9c…`; keep it for step 4.
   To start it with Windows, put a shortcut to `start-gateway.bat` in the Startup folder (`Win+R` → `shell:startup`).
3. Give the gateway an HTTPS address with **Tailscale Funnel** (free):
   `winget install Tailscale.Tailscale`, sign in, then run `tailscale funnel --bg 11435`.
   It prints the address, like `https://office-pc.your-name.ts.net` (the first time it shows a link to allow Funnel).
   (Cloudflare Tunnel works too, if your domain is on Cloudflare.)

On the **website** (shared hosting), add to `.env`:

```
LOCAL_AI_URL=https://office-pc.your-name.ts.net
LOCAL_AI_TOKEN=4f9c…            # the line the gateway printed
```

Then run `php artisan intelligence:setup --check` (cPanel → Terminal), or open Chat → ✨ and look for **On-device AI**.

The gateway lets through only requests with the token, and only the calls Chat Intelligence makes. Never forward
Ollama's own port (11434) to the internet. On the office PC, switch off sleep (Settings → System → Power).

## 4. PHP's time limit

A message takes about 5-15 seconds on a desktop CPU, more on a small server. The app always stops waiting in time for
PHP's `max_execution_time` and uses its basic writer instead of failing, but the AI needs time to answer: set
`max_execution_time` to **60** (cPanel → MultiPHP INI Editor; on a VPS, php.ini).

## Settings (`.env`)

| Setting | Default | |
|---|---|---|
| `LOCAL_AI_ENABLED` | `true` | `false` = always the basic writer |
| `LOCAL_AI_URL` | `http://127.0.0.1:11434` | Ollama, or the gateway's https address |
| `LOCAL_AI_TOKEN` | – | the gateway's token (section 3) |
| `LOCAL_AI_MODEL` | `llama3.2:3b` | any model from ollama.com/library |
| `LOCAL_AI_TIMEOUT` | `90` | most seconds to wait for one message |

## When it shows "Basic writer"

Run `php artisan intelligence:setup --check`: it says what is missing. The app's log (`storage/logs/laravel.log`, lines
with "Chat Intelligence") shows why a message wasn't written by the AI. After the AI was unreachable, the app waits a
minute before trying it again; opening the ✨ panel tries at once.
