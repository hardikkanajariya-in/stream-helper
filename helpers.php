<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function ensure_runtime_dirs(): void
{
    foreach ([DATA_DIR, LOG_DIR, YOUTUBE_ROOT, YOUTUBE_UPLOADS, YOUTUBE_STREAMS, YOUTUBE_LOGS] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }
    if (!file_exists(STREAMS_FILE)) {
        file_put_contents(STREAMS_FILE, "[]\n");
    }
}

function read_json_file(string $file, array $default = []): array
{
    if (!file_exists($file)) {
        return $default;
    }
    $raw = file_get_contents($file);
    if ($raw === false || trim($raw) === '') {
        return $default;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $default;
}

function write_json_file(string $file, array $data): void
{
    $tmp = $file . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    rename($tmp, $file);
}

function bytes_human(float $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return ($i === 0 ? (string)(int)$bytes : number_format($bytes, 1)) . ' ' . $units[$i];
}

function run_cmd(array $cmd, int $timeout = 30): array
{
    $escaped = array_map('escapeshellarg', $cmd);
    $command = implode(' ', $escaped) . ' 2>&1';
    $output = [];
    $code = 0;
    exec($command, $output, $code);
    return ['code' => $code, 'output' => implode("\n", $output)];
}

function safe_id(string $name): string
{
    $id = strtolower(trim($name));
    $id = preg_replace('/[^a-z0-9]+/', '-', $id) ?: 'stream';
    $id = trim($id, '-');
    return $id . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
}

function load_streams(): array
{
    ensure_runtime_dirs();
    return read_json_file(STREAMS_FILE, []);
}

function save_streams(array $streams): void
{
    ensure_runtime_dirs();
    write_json_file(STREAMS_FILE, array_values($streams));
}

function stream_by_id(string $id): ?array
{
    foreach (load_streams() as $stream) {
        if (($stream['id'] ?? '') === $id) {
            return $stream;
        }
    }
    return null;
}

function mask_stream_key(string $key): string
{
    if (strlen($key) <= 8) {
        return '****';
    }
    return substr($key, 0, 4) . '-****-****-' . substr($key, -4);
}

function normalize_path(string $path): string
{
    $path = trim($path);
    if ($path === '') return '';
    $real = realpath($path);
    return $real !== false ? $real : $path;
}

function path_starts_with(string $path, string $prefix): bool
{
    $path = rtrim(normalize_path($path), '/');
    $prefix = rtrim(normalize_path($prefix), '/');
    return $path === $prefix || str_starts_with($path . '/', $prefix . '/');
}

function is_protected_path(string $path): bool
{
    $path = rtrim(normalize_path($path), '/') ?: '/';
    foreach (STORAGE_PROTECTED_PATHS as $protected) {
        $protectedNorm = rtrim(normalize_path($protected), '/') ?: '/';
        if ($path === $protectedNorm || ($protectedNorm !== '/' && str_starts_with($path . '/', $protectedNorm . '/'))) {
            return true;
        }
        if ($protectedNorm === '/' && $path === '/') {
            return true;
        }
    }
    return false;
}

function is_delete_allowed(string $path): bool
{
    $path = normalize_path($path);
    if ($path === '' || !file_exists($path) || is_protected_path($path)) {
        return false;
    }
    foreach (DELETE_ALLOWED_PREFIXES as $prefix) {
        if (path_starts_with($path, $prefix)) {
            return true;
        }
    }
    return false;
}

function disk_overview(): array
{
    $total = (float) disk_total_space('/');
    $free = (float) disk_free_space('/');
    $used = max(0, $total - $free);
    return [
        'total_bytes' => $total,
        'used_bytes' => $used,
        'free_bytes' => $free,
        'used_human' => bytes_human($used),
        'free_human' => bytes_human($free),
        'total_human' => bytes_human($total),
        'used_percent' => $total > 0 ? round(($used / $total) * 100, 1) : 0,
    ];
}

function service_name_for_stream(string $id): string
{
    return 'stream-panel-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id) . '.service';
}

function shell_script_for_stream(array $stream): string
{
    $key = $stream['stream_key'] ?? '';
    $type = $stream['type'] ?? 'video_loop';
    $rtmp = 'rtmp://a.rtmp.youtube.com/live2/' . $key;
    $log = YOUTUBE_LOGS . '/' . ($stream['id'] ?? 'stream') . '.log';
    $video = $stream['video_path'] ?? '';
    $website = $stream['website_url'] ?? '';

    if ($type === 'single_video') {
        return "#!/usr/bin/env bash\nset -euo pipefail\nexec ffmpeg -hide_banner -re -i " . escapeshellarg($video) . " -c:v copy -c:a aac -b:a 128k -ar 44100 -f flv " . escapeshellarg($rtmp) . " >> " . escapeshellarg($log) . " 2>&1\n";
    }
    if ($type === 'website') {
        $width = (int)($stream['width'] ?? 1280);
        $height = (int)($stream['height'] ?? 720);
        $display = ':' . (int)($stream['display'] ?? 97);
        $overlay = $stream['overlay_text'] ?? '';
        $crop = $stream['crop'] ?? [];
        $cropFilter = '';
        if (!empty($crop['w']) && !empty($crop['h'])) {
            $cropFilter = 'crop=' . (int)$crop['w'] . ':' . (int)$crop['h'] . ':' . (int)($crop['x'] ?? 0) . ':' . (int)($crop['y'] ?? 0) . ',';
        }
        $draw = '';
        if ($overlay !== '') {
            $safeText = str_replace(["'", ':'], ['\\\\\'', '\\:'], $overlay);
            $draw = "drawtext=text='" . $safeText . "':x=40:y=40:fontsize=36:fontcolor=white:box=1:boxcolor=black@0.45,";
        }
        $vf = rtrim($cropFilter . $draw . 'format=yuv420p', ',');
        return "#!/usr/bin/env bash\nset -euo pipefail\nBROWSER_BIN=\$(command -v chromium || command -v chromium-browser || command -v google-chrome || true)\nif [ -z \"\$BROWSER_BIN\" ]; then echo 'Chromium not found' >&2; exit 1; fi\nXvfb " . escapeshellarg($display) . " -screen 0 {$width}x{$height}x24 >/tmp/xvfb-" . ($stream['id'] ?? 'stream') . ".log 2>&1 &\nXVFB_PID=\$!\ntrap 'kill \$XVFB_PID 2>/dev/null || true' EXIT\nsleep 2\nDISPLAY=" . escapeshellarg($display) . " \"\$BROWSER_BIN\" --no-sandbox --disable-dev-shm-usage --autoplay-policy=no-user-gesture-required --window-size={$width},{$height} --kiosk " . escapeshellarg($website) . " >/tmp/chrome-" . ($stream['id'] ?? 'stream') . ".log 2>&1 &\nsleep " . (int)($stream['start_delay'] ?? 10) . "\nexec ffmpeg -hide_banner -f x11grab -draw_mouse 0 -r 30 -s {$width}x{$height} -i " . escapeshellarg($display . '.0') . " -f lavfi -i anullsrc=channel_layout=stereo:sample_rate=44100 -vf " . escapeshellarg($vf) . " -c:v libx264 -preset veryfast -b:v 2500k -maxrate 2500k -bufsize 5000k -pix_fmt yuv420p -g 60 -c:a aac -b:a 128k -f flv " . escapeshellarg($rtmp) . " >> " . escapeshellarg($log) . " 2>&1\n";
    }
    return "#!/usr/bin/env bash\nset -euo pipefail\nexec ffmpeg -hide_banner -re -stream_loop -1 -i " . escapeshellarg($video) . " -c:v copy -c:a aac -b:a 128k -ar 44100 -f flv " . escapeshellarg($rtmp) . " >> " . escapeshellarg($log) . " 2>&1\n";
}

function systemd_unit_for_stream(array $stream): string
{
    $id = $stream['id'];
    $script = YOUTUBE_STREAMS . '/' . $id . '/start.sh';
    return "[Unit]\nDescription=Stream Panel YouTube Stream {$id}\nAfter=network-online.target\nWants=network-online.target\n\n[Service]\nType=simple\nWorkingDirectory=" . YOUTUBE_STREAMS . "/{$id}\nExecStart={$script}\nRestart=on-failure\nRestartSec=8\nKillSignal=SIGINT\nTimeoutStopSec=20\n\n[Install]\nWantedBy=multi-user.target\n";
}
