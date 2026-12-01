#!/bin/sh
# Arranca el servidor WebSocket en segundo plano y después Apache en primer plano.
set -e

PORT="${PORT:-10000}"
export PORT
# Apache escucha donde Render lo pide
echo "Listen ${PORT}" > /etc/apache2/ports.conf

# El servidor WebSocket se reinicia solo si se cae (por ejemplo, si MySQL tardó en despertar)
(
  while true; do
    php /var/www/html/ratchet-server.php || true
    echo "[entrypoint] el servidor WebSocket se detuvo; reintento en 3 s" >&2
    sleep 3
  done
) &

exec apache2-foreground
