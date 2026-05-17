<?php
require_once __DIR__ . '/config.php';

if (PHP_SAPI !== 'cli') {
    session_name(panel_config('session_name'));
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function ensure_runtime_files(): void
{
    foreach ([panel_config('data_dir'), panel_config('logs_dir')] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }
    if (!file_exists(panel_config('streams_file'))) {
        @file_put_contents(panel_config('streams_file'), "[]\n");
    }
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function panel_log(string $message, array $context = []): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message;
    if ($context) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES);
    }
    $line .= PHP_EOL;
    @file_put_contents(panel_config('panel_log_file'), $line, FILE_APPEND | LOCK_EX);
}

function is_logged_in(): bool
{
    return !empty($_SESSION['logged_in']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: /login.php');
        exit;
    }
}

function login_attempt(string $password): bool
{
    if (hash_equals((string)panel_config('panel_password'), $password)) {
        session_regenerate_id(true);
        $_SESSION['logged_in'] = true;
        $_SESSION['login_time'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
        panel_log('Login success');
        return true;
    }
    panel_log('Login failed');
    return false;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!$token || !hash_equals(csrf_token(), $token)) {
        json_response(['ok' => false, 'error' => 'Invalid CSRF token'], 419);
    }
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function load_streams(): array
{
    ensure_runtime_files();
    $file = panel_config('streams_file');
    $raw = @file_get_contents($file);
    $data = json_decode($raw ?: '[]', true);
    if (!is_array($data)) {
        return [];
    }
    return array_values(array_filter($data, 'is_array'));
}

function save_streams(array $streams): bool
{
    ensure_runtime_files();
    $file = panel_config('streams_file');
    $tmp = $file . '.tmp';
    $json = json_encode(array_values($streams), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
        return false;
    }
    return @rename($tmp, $file);
}

function get_stream_by_id(string $id): ?array
{
    foreach (load_streams() as $stream) {
        if (($stream['id'] ?? '') === $id) {
            return $stream;
        }
    }
    return null;
}

function replace_stream(array $stream): bool
{
    $streams = load_streams();
    $found = false;
    foreach ($streams as $index => $item) {
        if (($item['id'] ?? '') === $stream['id']) {
            $streams[$index] = $stream;
            $found = true;
            break;
        }
    }
    if (!$found) {
        $streams[] = $stream;
    }
    return save_streams($streams);
}

function delete_stream_from_json(string $id): bool
{
    $streams = array_values(array_filter(load_streams(), fn($s) => ($s['id'] ?? '') !== $id));
    return save_streams($streams);
}

function slugify_stream_id(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug);
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'stream-' . date('YmdHis');
    }
    $base = substr($slug, 0, 48);
    $slug = $base;
    $existing = array_column(load_streams(), 'id');
    $i = 2;
    while (in_array($slug, $existing, true)) {
        $slug = substr($base, 0, 42) . '-' . $i;
        $i++;
    }
    return $slug;
}

function valid_stream_id(string $id): bool
{
    return (bool)preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $id);
}

function mask_stream_key(?string $key): string
{
    $key = (string)$key;
    if (strlen($key) <= 8) {
        return '****';
    }
    return substr($key, 0, 4) . '-****-****-' . substr($key, -4);
}

function cli_command(array $args): array
{
    $cmd = 'sudo -n /usr/local/bin/stream-panel-cli';
    foreach ($args as $arg) {
        $cmd .= ' ' . escapeshellarg((string)$arg);
    }
    $output = [];
    $code = 0;
    exec($cmd . ' 2>&1', $output, $code);
    return ['code' => $code, 'output' => implode("\n", $output)];
}

function cli_json(array $args): array
{
    $res = cli_command($args);
    $json = json_decode($res['output'], true);
    if (!is_array($json)) {
        return ['ok' => false, 'error' => trim($res['output']) ?: 'Command failed', 'code' => $res['code']];
    }
    $json['code'] = $res['code'];
    return $json;
}

function human_bytes(float $bytes, int $precision = 1): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max(0, $bytes);
    $pow = $bytes > 0 ? min((int)floor(log($bytes, 1024)), count($units) - 1) : 0;
    $value = $bytes / (1024 ** $pow);
    return round($value, $precision) . ' ' . $units[$pow];
}

function read_cpu_sample(): array
{
    $line = trim(explode("\n", file_get_contents('/proc/stat'))[0] ?? '');
    $parts = preg_split('/\s+/', $line);
    array_shift($parts);
    $values = array_map('intval', $parts);
    $idle = ($values[3] ?? 0) + ($values[4] ?? 0);
    $total = array_sum($values);
    return ['idle' => $idle, 'total' => $total];
}

function read_net_sample(): array
{
    $rx = 0;
    $tx = 0;
    $lines = @file('/proc/net/dev') ?: [];
    foreach ($lines as $line) {
        if (!str_contains($line, ':')) {
            continue;
        }
        [$iface, $data] = array_map('trim', explode(':', $line, 2));
        if ($iface === 'lo') {
            continue;
        }
        $cols = preg_split('/\s+/', $data);
        $rx += (int)($cols[0] ?? 0);
        $tx += (int)($cols[8] ?? 0);
    }
    return ['rx' => $rx, 'tx' => $tx];
}

function read_memory(): array
{
    $raw = @file('/proc/meminfo') ?: [];
    $mem = [];
    foreach ($raw as $line) {
        if (preg_match('/^([A-Za-z_()]+):\s+(\d+)/', $line, $m)) {
            $mem[$m[1]] = (int)$m[2] * 1024;
        }
    }
    $total = $mem['MemTotal'] ?? 1;
    $available = $mem['MemAvailable'] ?? ($mem['MemFree'] ?? 0);
    $used = max(0, $total - $available);
    return [
        'total' => $total,
        'used' => $used,
        'available' => $available,
        'percent' => round(($used / max(1, $total)) * 100, 1),
    ];
}

function read_uptime(): string
{
    $raw = @file_get_contents('/proc/uptime');
    $seconds = (int)floatval(explode(' ', trim($raw ?: '0'))[0] ?? 0);
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    if ($days > 0) {
        return $days . 'd ' . $hours . 'h';
    }
    if ($hours > 0) {
        return $hours . 'h ' . $minutes . 'm';
    }
    return $minutes . 'm';
}

function get_metrics(): array
{
    ensure_runtime_files();
    $now = microtime(true);
    $cpu = read_cpu_sample();
    $net = read_net_sample();
    $cacheFile = panel_config('metrics_file');
    $old = json_decode(@file_get_contents($cacheFile) ?: '{}', true);
    if (!is_array($old)) {
        $old = [];
    }

    $cpuPercent = 0.0;
    if (isset($old['cpu']['total'], $old['cpu']['idle'])) {
        $totalDiff = $cpu['total'] - (int)$old['cpu']['total'];
        $idleDiff = $cpu['idle'] - (int)$old['cpu']['idle'];
        if ($totalDiff > 0) {
            $cpuPercent = round((1 - ($idleDiff / $totalDiff)) * 100, 1);
        }
    }

    $downloadSpeed = 0.0;
    $uploadSpeed = 0.0;
    if (isset($old['net']['rx'], $old['net']['tx'], $old['time'])) {
        $dt = max(0.1, $now - (float)$old['time']);
        $downloadSpeed = max(0, ($net['rx'] - (int)$old['net']['rx']) / $dt);
        $uploadSpeed = max(0, ($net['tx'] - (int)$old['net']['tx']) / $dt);
    }

    @file_put_contents($cacheFile, json_encode(['time' => $now, 'cpu' => $cpu, 'net' => $net]), LOCK_EX);

    $memory = read_memory();
    $diskTotal = @disk_total_space('/') ?: 1;
    $diskFree = @disk_free_space('/') ?: 0;
    $diskUsed = max(0, $diskTotal - $diskFree);

    $ffmpegCount = 0;
    exec('pgrep -fc ffmpeg 2>/dev/null', $pgrepOut, $pgrepCode);
    if ($pgrepCode === 0 && isset($pgrepOut[0])) {
        $ffmpegCount = (int)$pgrepOut[0];
    }

    return [
        'cpu' => $cpuPercent,
        'ram' => [
            'percent' => $memory['percent'],
            'used' => human_bytes($memory['used']),
            'total' => human_bytes($memory['total']),
        ],
        'disk' => [
            'percent' => round(($diskUsed / max(1, $diskTotal)) * 100, 1),
            'used' => human_bytes($diskUsed),
            'total' => human_bytes($diskTotal),
        ],
        'network' => [
            'upload_bps' => round($uploadSpeed),
            'download_bps' => round($downloadSpeed),
            'upload' => human_bytes($uploadSpeed) . '/s',
            'download' => human_bytes($downloadSpeed) . '/s',
        ],
        'uptime' => read_uptime(),
        'ffmpeg_count' => $ffmpegCount,
        'time' => date('H:i:s'),
    ];
}

function uploaded_videos(): array
{
    $dir = panel_config('engine_uploads_dir');
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '/*.mp4') ?: [];
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
    return array_map(fn($path) => [
        'name' => basename($path),
        'path' => $path,
        'size' => human_bytes(filesize($path) ?: 0),
        'modified' => date('Y-m-d H:i', filemtime($path) ?: time()),
    ], $files);
}

function status_label_class(string $status): string
{
    return match ($status) {
        'running' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
        'failed' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
        default => 'bg-slate-500/15 text-slate-300 border-slate-500/30',
    };
}

ensure_runtime_files();
