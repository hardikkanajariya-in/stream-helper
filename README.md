# Stream Panel

A lightweight PHP dashboard for managing YouTube livestreams from a VPS.

## Stack

- Nginx
- PHP-FPM
- Tailwind CDN + custom CSS
- Vanilla JavaScript polling every 2 seconds
- JSON file storage
- systemd + FFmpeg
- Optional website streaming through Chromium + Xvfb

## Features

- Simple password login
- Real-time CPU, RAM, disk, upload and download speed monitoring
- Stream listing with status
- Start / stop stream controls
- Create stream:
  - Infinite video loop
  - Single video stream that ends automatically
  - Website stream with crop settings and text overlay
- MP4 upload from panel
- Stream logs and panel logs
- Auto-delete logs older than 2 days
- GitHub Actions SSH deploy workflow

## First VPS install

Upload this project to the VPS or clone your GitHub repo, then run:

```bash
sudo PANEL_DOMAIN="panel.yourdomain.com" PANEL_PASSWORD="yourStrongPassword" bash deploy/deploy.sh
```

If you do not have a domain yet:

```bash
sudo PANEL_DOMAIN="_" PANEL_PASSWORD="yourStrongPassword" bash deploy/deploy.sh
```

Open:

```text
http://YOUR_VPS_IP
```

The login password is stored in:

```text
/var/www/stream-panel/config.local.php
```

## GitHub Actions deployment

Add these secrets in your GitHub repository:

```text
VPS_HOST        your server IP or domain
VPS_USER        root or a sudo-enabled user
VPS_PORT        22
VPS_SSH_KEY     private SSH key for deployment
PANEL_DOMAIN    panel.yourdomain.com or _
PANEL_PASSWORD  your panel password for first install
```

Then push to `main` or manually run the workflow.

The workflow uploads the project to:

```text
/tmp/stream-panel-release
```

Then runs:

```bash
sudo PANEL_DOMAIN="..." PANEL_PASSWORD="..." bash /tmp/stream-panel-release/deploy/deploy.sh
```

## DNS setup

Create an A record:

```text
panel.yourdomain.com -> VPS_PUBLIC_IP
```

Then run the deploy script with:

```bash
sudo PANEL_DOMAIN="panel.yourdomain.com" bash deploy/deploy.sh
```

## HTTPS

After DNS is connected, install Certbot:

```bash
sudo apt-get install -y certbot python3-certbot-nginx
sudo certbot --nginx -d panel.yourdomain.com
```

## Important paths

App:

```text
/var/www/stream-panel
```

Uploads:

```text
/opt/stream-panel/uploads
```

Stream start scripts:

```text
/opt/stream-panel/streams
```

Stream logs:

```text
/opt/stream-panel/logs
```

Streams JSON:

```text
/var/www/stream-panel/data/streams.json
```

## Security notes

- Change the default password immediately.
- Keep YouTube stream keys private.
- Use HTTPS before using the panel regularly.
- The dashboard allows only predefined systemd commands through `/usr/local/bin/stream-panel-cli`.
- Data and logs folders are blocked from public access in Nginx.

## Website stream notes

Website streaming uses:

```text
Xvfb -> Chromium -> FFmpeg x11grab -> YouTube RTMP
```

This can be heavy on a 1GB VPS. Video-loop streaming is much lighter.

## Troubleshooting

Check panel logs:

```bash
sudo tail -n 100 /var/www/stream-panel/logs/panel.log
```

Check a stream service:

```bash
sudo systemctl status stream-panel-your-stream-id
```

Check stream logs:

```bash
sudo tail -f /opt/stream-panel/logs/your-stream-id.log
sudo tail -f /opt/stream-panel/logs/your-stream-id-error.log
```

Check Nginx:

```bash
sudo nginx -t
sudo systemctl status nginx
```
