#!/bin/bash
set -euo pipefail

APP_DIR="/var/www/stream-panel"
ENGINE_DIR="/opt/stream-panel"
RELEASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PANEL_DOMAIN="${PANEL_DOMAIN:-_}"
PANEL_PASSWORD_VALUE="${PANEL_PASSWORD:-change-me-hardik}"
PHP_SOCKET="$(ls /run/php/php*-fpm.sock 2>/dev/null | sort -V | tail -n 1 || true)"

echo "========================================"
echo " Stream Panel Deploy"
echo "========================================"
echo "Release: $RELEASE_DIR"
echo "App:     $APP_DIR"
echo "Domain:  $PANEL_DOMAIN"

if [ "${EUID}" -ne 0 ]; then
  echo "Run as root or with sudo."
  exit 1
fi

echo "[1/9] Installing packages..."
apt-get update -y
DEBIAN_FRONTEND=noninteractive apt-get install -y nginx php-fpm php-cli php-mbstring ffmpeg curl htop rsync sudo cron xvfb fonts-dejavu-core
if ! command -v chromium >/dev/null 2>&1 && ! command -v chromium-browser >/dev/null 2>&1; then
  DEBIAN_FRONTEND=noninteractive apt-get install -y chromium || DEBIAN_FRONTEND=noninteractive apt-get install -y chromium-browser || true
fi

PHP_SOCKET="$(ls /run/php/php*-fpm.sock 2>/dev/null | sort -V | tail -n 1 || true)"
if [ -z "$PHP_SOCKET" ]; then
  echo "Could not find PHP-FPM socket in /run/php."
  exit 1
fi

echo "[2/9] Creating directories..."
mkdir -p "$APP_DIR" "$ENGINE_DIR/uploads" "$ENGINE_DIR/streams" "$ENGINE_DIR/logs"
mkdir -p "$APP_DIR/data" "$APP_DIR/logs"

echo "[3/9] Copying app files..."
rsync -a --delete \
  --exclude '/data/' \
  --exclude '/logs/' \
  --exclude '/config.local.php' \
  --exclude '/.git/' \
  --exclude '/.github/' \
  "$RELEASE_DIR/" "$APP_DIR/"

if [ ! -f "$APP_DIR/config.local.php" ]; then
  echo "[4/9] Creating config.local.php..."
  cat > "$APP_DIR/config.local.php" <<PHP
<?php
return [
    'owner_name' => 'Hardik',
    'panel_password' => '$PANEL_PASSWORD_VALUE',
];
PHP
else
  echo "[4/9] Keeping existing config.local.php."
fi

if [ ! -f "$APP_DIR/data/streams.json" ]; then
  echo "[]" > "$APP_DIR/data/streams.json"
fi

touch "$APP_DIR/logs/panel.log"

echo "[5/9] Setting permissions..."
chown -R root:www-data "$APP_DIR"
chmod -R 755 "$APP_DIR"
chown -R www-data:www-data "$APP_DIR/data" "$APP_DIR/logs" "$ENGINE_DIR/uploads"
chmod -R 775 "$APP_DIR/data" "$APP_DIR/logs" "$ENGINE_DIR/uploads"
chmod -R 755 "$ENGINE_DIR/streams" "$ENGINE_DIR/logs"

cat > "$APP_DIR/.user.ini" <<'INI'
upload_max_filesize = 2048M
post_max_size = 2048M
max_execution_time = 3600
max_input_time = 3600
memory_limit = 256M
INI

echo "[6/9] Installing CLI wrapper and sudo rule..."
cat > /usr/local/bin/stream-panel-cli <<'SHCLI'
#!/bin/bash
exec /usr/bin/php /var/www/stream-panel/panel_cli.php "$@"
SHCLI
chmod 755 /usr/local/bin/stream-panel-cli

cat > /etc/sudoers.d/stream-panel <<'SUDOERS'
www-data ALL=(root) NOPASSWD: /usr/local/bin/stream-panel-cli *
SUDOERS
chmod 440 /etc/sudoers.d/stream-panel
visudo -cf /etc/sudoers.d/stream-panel >/dev/null

echo "[7/9] Configuring Nginx..."
cat > /etc/nginx/sites-available/stream-panel.conf <<NGINX
server {
    listen 80;
    server_name ${PANEL_DOMAIN};
    root ${APP_DIR};
    index index.php;

    client_max_body_size 2048M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ ^/(data|logs|deploy|\.github)/ {
        deny all;
    }

    location ~ ^/(config|config\.local|helpers|auth|panel_cli).*\.php$ {
        deny all;
    }

    location ~ /\. {
        deny all;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${PHP_SOCKET};
        fastcgi_read_timeout 3600;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/stream-panel.conf /etc/nginx/sites-enabled/stream-panel.conf
rm -f /etc/nginx/sites-enabled/default
nginx -t

echo "[8/9] Adding log cleanup cron..."
cat > /etc/cron.d/stream-panel-cleanup <<'CRON'
0 3 * * * root find /opt/stream-panel/logs /var/www/stream-panel/logs -type f -mtime +2 -delete
CRON
chmod 644 /etc/cron.d/stream-panel-cleanup

echo "[9/9] Restarting services and syncing stream services..."
systemctl enable nginx >/dev/null 2>&1 || true
systemctl restart nginx
systemctl restart cron || true
systemctl restart "$(basename "$PHP_SOCKET" .sock)" 2>/dev/null || systemctl restart php*-fpm 2>/dev/null || true
/usr/local/bin/stream-panel-cli sync >/dev/null 2>&1 || true

echo "========================================"
echo " Deploy complete."
echo " Panel URL: http://${PANEL_DOMAIN}"
echo " Default password: ${PANEL_PASSWORD_VALUE}"
echo " Change it in: ${APP_DIR}/config.local.php"
echo "========================================"
