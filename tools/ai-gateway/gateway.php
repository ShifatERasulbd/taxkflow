<?php

/**
 * Chat Intelligence AI gateway: lets the task manager use Ollama on THIS machine when the website is hosted
 * somewhere Ollama can't be installed (shared hosting). Ollama has no password of its own, so it must never be
 * reachable from the internet; this gateway is, and it lets through only requests that carry the secret token,
 * and only the few Ollama calls Chat Intelligence makes.
 *
 * Run it with start-gateway.bat (Windows) or start-gateway.sh (Linux), which make the token on first start.
 * It listens on 127.0.0.1 only: a tunnel (Tailscale Funnel or Cloudflare Tunnel) gives it its https address.
 * See docs/chat-intelligence-server.md.
 */

const OLLAMA = 'http://127.0.0.1:11434';
const MAX_BODY = 1_000_000;
const ALLOWED = [
    'GET /api/version',
    'GET /api/tags',
    'POST /api/chat',
    'POST /api/generate',
    'POST /api/pull',
];

$token = trim((string) (getenv('AI_GATEWAY_TOKEN') ?: @file_get_contents(__DIR__.'/token.txt')));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

function reply(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
}

if ($path === '/' && $method === 'GET') {
    // A plain check that the gateway is up (says nothing else)
    reply(200, ['gateway' => 'chat-intelligence', 'ok' => true]);

    return;
}

if (strlen($token) < 24) {
    reply(503, ['error' => 'The gateway has no token yet: start it with start-gateway.bat or start-gateway.sh.']);

    return;
}

$sent = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
if (! preg_match('/^Bearer\s+(.+)$/i', $sent, $m) || ! hash_equals($token, trim($m[1]))) {
    // A wrong token is told nothing, and waits a moment, so guessing is slow
    usleep(500_000);
    reply(401, ['error' => 'Unauthorized']);

    return;
}

if (! in_array($method.' '.$path, ALLOWED, true)) {
    reply(404, ['error' => 'Not available through the gateway']);

    return;
}

$body = $method === 'POST' ? (string) file_get_contents('php://input', false, null, 0, MAX_BODY + 1) : '';
if (strlen($body) > MAX_BODY) {
    reply(413, ['error' => 'Too large']);

    return;
}

// Pass it on to Ollama, and its answer back as it comes (a model download reports its progress line by line)
while (ob_get_level() > 0) {
    ob_end_flush();
}
$started = false;
$curl = curl_init(OLLAMA.$path);
curl_setopt_array($curl, [
    CURLOPT_CUSTOMREQUEST => $method,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => $path === '/api/pull' ? 0 : 300,
    CURLOPT_HEADERFUNCTION => function ($curl, string $line): int {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $line, $m)) {
            http_response_code((int) $m[1]);
        } elseif (preg_match('/^Content-Type:\s*(.+)$/i', trim($line), $m)) {
            header('Content-Type: '.$m[1]);
        }

        return strlen($line);
    },
    CURLOPT_WRITEFUNCTION => function ($curl, string $data) use (&$started): int {
        $started = true;
        echo $data;
        flush();

        return strlen($data);
    },
]);
if ($method === 'POST') {
    curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
}
if (curl_exec($curl) === false && ! $started) {
    reply(502, ['error' => 'Ollama is not running on the AI machine: '.curl_error($curl)]);
}
curl_close($curl);
