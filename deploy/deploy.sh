#!/usr/bin/env bash
set -euo pipefail

PANEL_DOMAIN="${PANEL_DOMAIN:-_}"
PANEL_PASSWORD="${PANEL_PASSWORD:-}"
SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEST_DIR="/var/www/stream-panel"
PHP_VERSION="8.3"

if [ "$(id -u)" -ne 0 ]; then
  echo "Run as root or with sudo"
  exit 1
fi

apt-get update
apt-get install -y nginx php${PHP_VERSION}-cli php${PHP_VERSION}-fpm php${PHP_VERSION}-curl php${PHP_VERSION}-mbstring php${PHP_VERSION}-xml php${PHP_VERSION}-zip unzip ffmpeg sudo util-linux
systemctl enable --now php${PHP_VERSION}-fpm nginx

mkdir -p "$DEST_DIR" /opt/youtube-live/{uploads,streams,logs}
rsync -a --delete \
  --exclude 'config.local.php' \
  --exclude 'data/streams.json' \
  --exclude 'data/storage_scan_status.json' \
  --exclude 'data/storage_scan_result.json' \
  --exclude 'data/storage_large_files.json' \
  "$SRC_DIR/" "$DEST_DIR/"

mkdir -p "$DEST_DIR/data" "$DEST_DIR/logs"
[ -f "$DEST_DIR/data/streams.json" ] || echo '[]' > "$DEST_DIR/data/streams.json"

if [ -n "$PANEL_PASSWORD" ] && [ ! -f "$DEST_DIR/config.local.php" ]; then
  cat > "$DEST_DIR/config.local.php" <<PHP
<?php
const LOCAL_PANEL_PASSWORD = '$(printf "%s" "$PANEL_PASSWORD" | sed "s/'/\\\\'/g")';
PHP
fi

chown -R www-data:www-data "$DEST_DIR" /opt/youtube-live
chmod -R 775 "$DEST_DIR/data" "$DEST_DIR/logs" /opt/youtube-live

cat > /etc/sudoers.d/stream-panel <<'EOF'
www-data ALL=(root) NOPASSWD: /usr/bin/php /var/www/stream-panel/panel_cli.php *
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl start stream-panel-*.service
www-data ALL=(root) NOPASSWD: /usr/bin/systemctl stop stream-panel-*.service
EOF
chmod 440 /etc/sudoers.d/stream-panel
visudo -cf /etc/sudoers.d/stream-panel

cat > /etc/cron.d/stream-panel-cleanup <<'EOF'
0 3 * * * root find /opt/youtube-live/logs -type f -mtime +2 -delete; find /var/www/stream-panel/logs -type f -mtime +2 -delete; journalctl --vacuum-time=2d >/dev/null 2>&1
EOF

PHP_SOCKET="/run/php/php${PHP_VERSION}-fpm.sock"
cat > /etc/nginx/sites-available/stream-panel.conf <<EOF
server {
    listen 80;
    server_name ${PANEL_DOMAIN};
    root ${DEST_DIR};
    index index.php;
    client_max_body_size 2048M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ ^/(data|logs|deploy|\.github)/ { deny all; }
    location ~ ^/(config|config\.local|helpers|auth|panel_cli).*\.php$ { deny all; }
    location ~ /\. { deny all; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${PHP_SOCKET};
        fastcgi_read_timeout 3600;
    }
}
EOF
ln -sf /etc/nginx/sites-available/stream-panel.conf /etc/nginx/sites-enabled/stream-panel.conf
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx

echo "Done. Open http://${PANEL_DOMAIN}"
