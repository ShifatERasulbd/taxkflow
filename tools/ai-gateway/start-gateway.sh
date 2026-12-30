#!/bin/sh
# Chat Intelligence AI gateway (Linux / macOS): run this on the machine that has Ollama, and keep it running.
# It makes the secret token on first start, then listens on http://127.0.0.1:11435 for the tunnel.
# See docs/chat-intelligence-server.md
set -e
cd "$(dirname "$0")"

if [ ! -f token.txt ]; then
    php -r "file_put_contents('token.txt', bin2hex(random_bytes(32)));"
    chmod 600 token.txt
    echo "A new token was made. Put this line in the website's .env:"
    echo
fi
echo "    LOCAL_AI_TOKEN=$(cat token.txt)"
echo
echo "Gateway running on http://127.0.0.1:11435  (Ctrl+C to stop it)"
exec php -S 127.0.0.1:11435 gateway.php
