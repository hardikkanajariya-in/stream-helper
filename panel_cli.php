<?php
require_once __DIR__ . '/helpers.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

function out_json(array $data, int $code = 0): never
{
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($code);
}

function cli_fail(string $message, int $code = 1): never
{
    out_json(['ok' => false, 'error' => $message], $code);
}

function sh_quote(string $value): string
{
    return "'" . str_replace("'", "'\"'\"'", $value) . "'";
}

function service_name_for(string $id): string
{
    if (!valid_stream_id($id)) {
        cli_fail('Invalid stream id');
    }
    return 'stream-panel-' . $id . '.service';
}

function stream_dir_for(string $id): string
{
    return rtrim(panel_config('engine_streams_dir'), '/') . '/' . $id;
}

function log_file_for(string $id): string
{
    return rtrim(panel_config('engine_logs_dir'), '/') . '/' . $id . '.log';
}

function ensure_engine_dirs(): void
{
    foreach ([panel_config('engine_dir'), panel_config('engine_uploads_dir'), panel_config('engine_streams_dir'), panel_config('engine_logs_dir')] as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
    }
}

function safe_int(mixed $value, int $default, int $min, int $max): int
{
    $int = filter_var($value, FILTER_VALIDATE_INT);
    if ($int === false) {
        $int = $default;
    }
    return max($min, min($max, (int)$int));
}

function ffmpeg_drawtext_escape(string $text): string
{
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace(':', '\\:', $text);
    $text = str_replace("'", "\\'", $text);
    $text = str_replace('%', '\\%', $text);
    $text = str_replace("\n", ' ', $text);
    return $text;
}

function drawtext_position(string $position): array
{
    return match ($position) {
        'top-right' => ['x' => 'w-tw-40', 'y' => '40'],
        'bottom-left' => ['x' => '40', 'y' => 'h-th-40'],
        'bottom-right' => ['x' => 'w-tw-40', 'y' => 'h-th-40'],
        default => ['x' => '40', 'y' => '40'],
    };
}

function build_video_script(array $stream): string
{
    $id = $stream['id'];
    $type = $stream['type'];
    $video = (string)($stream['video_path'] ?? '');
    $streamKey = (string)($stream['stream_key'] ?? '');
    $rtmp = (string)panel_config('rtmp_url');
    $loopArg = $type === 'video_loop' ? '-stream_loop -1' : '';
    $shortest = '-shortest';
    $videoBitrate = panel_config('default_video_bitrate', '2200k');
    $audioBitrate = panel_config('default_audio_bitrate', '128k');

    return "#!/bin/bash\n" .
        "set -e\n" .
        "VIDEO=" . sh_quote($video) . "\n" .
        "STREAM_KEY=" . sh_quote($streamKey) . "\n" .
        "RTMP_URL=" . sh_quote($rtmp) . "\n" .
        "if [ ! -f \"$VIDEO\" ]; then echo \"Video file not found: $VIDEO\"; exit 1; fi\n" .
        "exec ffmpeg -hide_banner -nostdin -re $loopArg \\\n" .
        "  -i \"$VIDEO\" \\\n" .
        "  -f lavfi -i anullsrc=channel_layout=stereo:sample_rate=44100 \\\n" .
        "  -map 0:v:0 -map 1:a:0 \\\n" .
        "  -c:v copy \\\n" .
        "  -c:a aac -b:a " . sh_quote($audioBitrate) . " -ar 44100 \\\n" .
        "  $shortest \\\n" .
        "  -f flv \"$RTMP_URL/$STREAM_KEY\"\n";
}

function build_website_filter(array $stream): string
{
    $width = safe_int($stream['width'] ?? 1280, 1280, 640, 1920);
    $height = safe_int($stream['height'] ?? 720, 720, 360, 1920);
    $cropEnabled = !empty($stream['crop_enabled']);
    $parts = [];

    if ($cropEnabled) {
        $cw = safe_int($stream['crop_w'] ?? $width, $width, 100, $width);
        $ch = safe_int($stream['crop_h'] ?? $height, $height, 100, $height);
        $cx = safe_int($stream['crop_x'] ?? 0, 0, 0, $width - 1);
        $cy = safe_int($stream['crop_y'] ?? 0, 0, 0, $height - 1);
        if ($cx + $cw > $width) {
            $cw = $width - $cx;
        }
        if ($cy + $ch > $height) {
            $ch = $height - $cy;
        }
        $parts[] = "crop={$cw}:{$ch}:{$cx}:{$cy}";
        $parts[] = "scale={$width}:{$height}";
    }

    $parts[] = 'format=yuv420p';

    $overlayText = trim((string)($stream['overlay_text'] ?? ''));
    if ($overlayText !== '') {
        $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
        $fontsize = safe_int($stream['overlay_size'] ?? 34, 34, 16, 96);
        $pos = drawtext_position((string)($stream['overlay_position'] ?? 'top-left'));
        $text = ffmpeg_drawtext_escape(mb_substr($overlayText, 0, 140));
        $parts[] = "drawtext=fontfile={$font}:text='{$text}':fontcolor=white:fontsize={$fontsize}:box=1:boxcolor=black@0.50:boxborderw=14:x={$pos['x']}:y={$pos['y']}";
    }

    return implode(',', $parts);
}

function display_number_for(string $id): int
{
    return 50 + (abs(crc32($id)) % 40);
}

function build_website_script(array $stream): string
{
    $id = $stream['id'];
    $url = (string)($stream['website_url'] ?? '');
    $streamKey = (string)($stream['stream_key'] ?? '');
    $rtmp = (string)panel_config('rtmp_url');
    $width = safe_int($stream['width'] ?? 1280, 1280, 640, 1920);
    $height = safe_int($stream['height'] ?? 720, 720, 360, 1920);
    $display = ':' . display_number_for($id);
    $filter = build_website_filter($stream);
    $videoBitrate = (string)($stream['video_bitrate'] ?? panel_config('default_video_bitrate', '2200k'));
    $audioBitrate = panel_config('default_audio_bitrate', '128k');
    $userData = '/tmp/stream-panel-chrome-' . $id;

    return "#!/bin/bash\n" .
        "set -e\n" .
        "URL=" . sh_quote($url) . "\n" .
        "STREAM_KEY=" . sh_quote($streamKey) . "\n" .
        "RTMP_URL=" . sh_quote($rtmp) . "\n" .
        "DISPLAY_NUM=" . sh_quote($display) . "\n" .
        "WIDTH=" . sh_quote((string)$width) . "\n" .
        "HEIGHT=" . sh_quote((string)$height) . "\n" .
        "USER_DATA_DIR=" . sh_quote($userData) . "\n" .
        "FILTER=$(cat <<'FILTEREOF'\n" . $filter . "\nFILTEREOF\n)\n" .
        "BROWSER_BIN=$(command -v chromium || command -v chromium-browser || command -v google-chrome || command -v google-chrome-stable || true)\n" .
        "if [ -z \"$BROWSER_BIN\" ]; then echo \"No Chromium/Chrome browser found\"; exit 1; fi\n" .
        "pkill -f \"Xvfb $DISPLAY_NUM\" 2>/dev/null || true\n" .
        "pkill -f \"$USER_DATA_DIR\" 2>/dev/null || true\n" .
        "rm -rf \"$USER_DATA_DIR\"\n" .
        "Xvfb \"$DISPLAY_NUM\" -screen 0 \"${WIDTH}x${HEIGHT}x24\" &\n" .
        "XVFB_PID=$!\n" .
        "cleanup() { kill $XVFB_PID 2>/dev/null || true; pkill -f \"$USER_DATA_DIR\" 2>/dev/null || true; }\n" .
        "trap cleanup EXIT\n" .
        "sleep 3\n" .
        "export DISPLAY=\"$DISPLAY_NUM\"\n" .
        "\"$BROWSER_BIN\" --no-sandbox --disable-gpu --disable-dev-shm-usage --autoplay-policy=no-user-gesture-required --window-size=\"${WIDTH},${HEIGHT}\" --user-data-dir=\"$USER_DATA_DIR\" --kiosk \"$URL\" &\n" .
        "sleep 15\n" .
        "exec ffmpeg -hide_banner -nostdin \\\n" .
        "  -f x11grab -video_size \"${WIDTH}x${HEIGHT}\" -framerate 30 -i \"${DISPLAY_NUM}.0\" \\\n" .
        "  -f lavfi -i anullsrc=channel_layout=stereo:sample_rate=44100 \\\n" .
        "  -vf \"$FILTER\" \\\n" .
        "  -c:v libx264 -preset veryfast -b:v " . sh_quote($videoBitrate) . " -maxrate " . sh_quote($videoBitrate) . " -bufsize 4400k -r 30 -g 60 \\\n" .
        "  -c:a aac -b:a " . sh_quote($audioBitrate) . " -ar 44100 \\\n" .
        "  -f flv \"$RTMP_URL/$STREAM_KEY\"\n";
}

function build_start_script(array $stream): string
{
    $type = $stream['type'] ?? '';
    if ($type === 'video_loop' || $type === 'video_once') {
        return build_video_script($stream);
    }
    if ($type === 'website') {
        return build_website_script($stream);
    }
    cli_fail('Unsupported stream type');
}

function ensure_stream_service(string $id): void
{
    $stream = get_stream_by_id($id);
    if (!$stream) {
        cli_fail('Stream not found');
    }
    ensure_engine_dirs();
    $dir = stream_dir_for($id);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $script = $dir . '/start.sh';
    file_put_contents($script, build_start_script($stream));
    chmod($script, 0755);

    $service = service_name_for($id);
    $servicePath = '/etc/systemd/system/' . $service;
    $restart = ($stream['type'] ?? '') === 'video_once' ? 'on-failure' : 'always';
    $logFile = log_file_for($id);
    $errFile = rtrim(panel_config('engine_logs_dir'), '/') . '/' . $id . '-error.log';
    $serviceContent = "[Unit]\n" .
        "Description=Stream Panel - {$id}\n" .
        "After=network-online.target\n" .
        "Wants=network-online.target\n\n" .
        "[Service]\n" .
        "Type=simple\n" .
        "ExecStart={$script}\n" .
        "Restart={$restart}\n" .
        "RestartSec=10\n" .
        "WorkingDirectory={$dir}\n" .
        "StandardOutput=append:{$logFile}\n" .
        "StandardError=append:{$errFile}\n\n" .
        "[Install]\n" .
        "WantedBy=multi-user.target\n";
    file_put_contents($servicePath, $serviceContent);
    chmod($servicePath, 0644);
    system('systemctl daemon-reload >/dev/null 2>&1');
}

function systemctl_string(string $cmd): string
{
    $out = [];
    exec($cmd . ' 2>&1', $out, $code);
    return trim(implode("\n", $out));
}

function stream_status(string $id): array
{
    $service = service_name_for($id);
    $isActive = systemctl_string('systemctl is-active ' . escapeshellarg($service));
    $isEnabled = systemctl_string('systemctl is-enabled ' . escapeshellarg($service));
    $status = match ($isActive) {
        'active', 'activating' => 'running',
        'failed' => 'failed',
        default => 'stopped',
    };
    return [
        'ok' => true,
        'id' => $id,
        'service' => $service,
        'status' => $status,
        'systemd' => $isActive,
        'enabled' => $isEnabled,
        'log_file' => log_file_for($id),
    ];
}

function tail_log(string $id, int $lines = 160): string
{
    $lines = max(20, min(1000, $lines));
    $log = log_file_for($id);
    $err = rtrim(panel_config('engine_logs_dir'), '/') . '/' . $id . '-error.log';
    $cmd = 'bash -lc ' . escapeshellarg('touch ' . escapeshellarg($log) . ' ' . escapeshellarg($err) . ' && { echo "--- stream log ---"; tail -n ' . $lines . ' ' . escapeshellarg($log) . '; echo; echo "--- error log ---"; tail -n ' . $lines . ' ' . escapeshellarg($err) . '; }');
    return systemctl_string($cmd);
}

$cmd = $argv[1] ?? '';
$id = $argv[2] ?? '';

try {
    if ($cmd === 'sync') {
        foreach (load_streams() as $stream) {
            if (!empty($stream['id']) && valid_stream_id($stream['id'])) {
                ensure_stream_service($stream['id']);
            }
        }
        out_json(['ok' => true, 'message' => 'Synced services']);
    }

    if ($cmd === 'ensure') {
        ensure_stream_service($id);
        out_json(['ok' => true, 'message' => 'Service created', 'status' => stream_status($id)]);
    }

    if ($cmd === 'start') {
        ensure_stream_service($id);
        $service = service_name_for($id);
        system('systemctl enable ' . escapeshellarg($service) . ' >/dev/null 2>&1');
        system('systemctl start ' . escapeshellarg($service) . ' >/dev/null 2>&1', $code);
        out_json(['ok' => $code === 0, 'message' => $code === 0 ? 'Stream started' : 'Start failed', 'status' => stream_status($id)], $code);
    }

    if ($cmd === 'stop') {
        $service = service_name_for($id);
        system('systemctl stop ' . escapeshellarg($service) . ' >/dev/null 2>&1', $code);
        out_json(['ok' => $code === 0, 'message' => $code === 0 ? 'Stream stopped' : 'Stop failed', 'status' => stream_status($id)], $code);
    }

    if ($cmd === 'status') {
        out_json(stream_status($id));
    }

    if ($cmd === 'logs') {
        $lines = isset($argv[3]) ? (int)$argv[3] : 160;
        out_json(['ok' => true, 'logs' => tail_log($id, $lines)]);
    }

    if ($cmd === 'delete') {
        $service = service_name_for($id);
        system('systemctl stop ' . escapeshellarg($service) . ' >/dev/null 2>&1');
        system('systemctl disable ' . escapeshellarg($service) . ' >/dev/null 2>&1');
        @unlink('/etc/systemd/system/' . $service);
        system('systemctl daemon-reload >/dev/null 2>&1');
        $dir = stream_dir_for($id);
        if (is_dir($dir)) {
            system('rm -rf ' . escapeshellarg($dir));
        }
        out_json(['ok' => true, 'message' => 'Service deleted']);
    }

    cli_fail('Unknown command: ' . $cmd);
} catch (Throwable $e) {
    cli_fail($e->getMessage(), 1);
}
