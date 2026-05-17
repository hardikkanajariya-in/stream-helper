<?php
require_once __DIR__ . '/helpers.php';
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(['ok' => false, 'error' => 'POST required'], 405);
    }
    verify_csrf();
}

function safe_upload_name(string $name): string
{
    $base = pathinfo($name, PATHINFO_FILENAME);
    $base = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $base);
    $base = trim($base, '-_.');
    if ($base === '') {
        $base = 'video';
    }
    return substr($base, 0, 80) . '-' . date('Ymd-His') . '.mp4';
}

function handle_video_upload(): ?string
{
    if (empty($_FILES['video_upload']) || ($_FILES['video_upload']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $_FILES['video_upload'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed. PHP upload error: ' . $file['error']);
    }
    $maxBytes = (int)panel_config('max_upload_mb', 2048) * 1024 * 1024;
    if (($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException('File is too large. Max allowed: ' . panel_config('max_upload_mb') . ' MB');
    }
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if ($ext !== 'mp4') {
        throw new RuntimeException('Only MP4 upload is allowed.');
    }
    $dir = panel_config('engine_uploads_dir');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('Upload folder is not writable: ' . $dir);
    }
    $target = rtrim($dir, '/') . '/' . safe_upload_name($file['name']);
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not move uploaded file.');
    }
    @chmod($target, 0644);
    return $target;
}

function validate_video_path(string $path): string
{
    $path = trim($path);
    if ($path === '') {
        throw new RuntimeException('Video path is required.');
    }
    if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'mp4') {
        throw new RuntimeException('Video must be an MP4 file.');
    }
    if (!file_exists($path)) {
        throw new RuntimeException('Video file does not exist: ' . $path);
    }
    return $path;
}

try {
    if ($action === 'metrics') {
        json_response(['ok' => true, 'metrics' => get_metrics()]);
    }

    if ($action === 'streams') {
        $streams = load_streams();
        foreach ($streams as &$stream) {
            $status = cli_json(['status', $stream['id']]);
            $stream['masked_key'] = mask_stream_key($stream['stream_key'] ?? '');
            unset($stream['stream_key']);
            $stream['status'] = $status['status'] ?? 'stopped';
            $stream['systemd'] = $status['systemd'] ?? 'unknown';
        }
        json_response(['ok' => true, 'streams' => $streams]);
    }

    if ($action === 'start_stream') {
        require_post();
        $id = $_POST['id'] ?? '';
        if (!valid_stream_id($id)) {
            json_response(['ok' => false, 'error' => 'Invalid stream id'], 422);
        }
        $res = cli_json(['start', $id]);
        panel_log('Start stream', ['id' => $id, 'ok' => $res['ok'] ?? false]);
        json_response($res, !empty($res['ok']) ? 200 : 500);
    }

    if ($action === 'stop_stream') {
        require_post();
        $id = $_POST['id'] ?? '';
        if (!valid_stream_id($id)) {
            json_response(['ok' => false, 'error' => 'Invalid stream id'], 422);
        }
        $res = cli_json(['stop', $id]);
        panel_log('Stop stream', ['id' => $id, 'ok' => $res['ok'] ?? false]);
        json_response($res, !empty($res['ok']) ? 200 : 500);
    }

    if ($action === 'delete_stream') {
        require_post();
        $id = $_POST['id'] ?? '';
        if (!valid_stream_id($id)) {
            json_response(['ok' => false, 'error' => 'Invalid stream id'], 422);
        }
        cli_json(['stop', $id]);
        $res = cli_json(['delete', $id]);
        delete_stream_from_json($id);
        panel_log('Delete stream', ['id' => $id]);
        json_response($res);
    }

    if ($action === 'stream_logs') {
        $id = $_GET['id'] ?? $_POST['id'] ?? '';
        $lines = (int)($_GET['lines'] ?? $_POST['lines'] ?? 160);
        if (!valid_stream_id($id)) {
            json_response(['ok' => false, 'error' => 'Invalid stream id'], 422);
        }
        $res = cli_json(['logs', $id, (string)$lines]);
        json_response($res, !empty($res['ok']) ? 200 : 500);
    }

    if ($action === 'panel_logs') {
        $lines = max(20, min(1000, (int)($_GET['lines'] ?? 200)));
        $file = panel_config('panel_log_file');
        if (!file_exists($file)) {
            @touch($file);
        }
        $cmd = 'tail -n ' . (int)$lines . ' ' . escapeshellarg($file) . ' 2>&1';
        $out = shell_exec($cmd) ?: '';
        json_response(['ok' => true, 'logs' => $out ?: 'No panel logs yet.']);
    }

    if ($action === 'uploaded_videos') {
        json_response(['ok' => true, 'files' => uploaded_videos()]);
    }

    if ($action === 'create_stream') {
        require_post();
        $name = trim((string)($_POST['name'] ?? ''));
        $type = (string)($_POST['type'] ?? '');
        $streamKey = trim((string)($_POST['stream_key'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Stream name is required.');
        }
        if ($streamKey === '') {
            throw new RuntimeException('YouTube stream key is required.');
        }
        if (!in_array($type, ['video_loop', 'video_once', 'website'], true)) {
            throw new RuntimeException('Invalid stream type.');
        }

        $id = slugify_stream_id($name);
        $stream = [
            'id' => $id,
            'name' => mb_substr($name, 0, 120),
            'type' => $type,
            'stream_key' => $streamKey,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($type === 'video_loop' || $type === 'video_once') {
            $uploaded = handle_video_upload();
            $path = $uploaded ?: trim((string)($_POST['existing_video'] ?? ''));
            if ($path === '') {
                $path = trim((string)($_POST['video_path'] ?? ''));
            }
            $stream['video_path'] = validate_video_path($path);
        }

        if ($type === 'website') {
            $url = trim((string)($_POST['website_url'] ?? ''));
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $url)) {
                throw new RuntimeException('Valid website URL is required.');
            }
            $width = max(640, min(1920, (int)($_POST['width'] ?? 1280)));
            $height = max(360, min(1920, (int)($_POST['height'] ?? 720)));
            $stream['website_url'] = $url;
            $stream['width'] = $width;
            $stream['height'] = $height;
            $stream['crop_enabled'] = !empty($_POST['crop_enabled']);
            $stream['crop_x'] = max(0, (int)($_POST['crop_x'] ?? 0));
            $stream['crop_y'] = max(0, (int)($_POST['crop_y'] ?? 0));
            $stream['crop_w'] = max(100, min($width, (int)($_POST['crop_w'] ?? $width)));
            $stream['crop_h'] = max(100, min($height, (int)($_POST['crop_h'] ?? $height)));
            $stream['overlay_text'] = trim(strip_tags((string)($_POST['overlay_text'] ?? '')));
            $stream['overlay_position'] = in_array(($_POST['overlay_position'] ?? ''), ['top-left', 'top-right', 'bottom-left', 'bottom-right'], true) ? $_POST['overlay_position'] : 'top-left';
            $stream['overlay_size'] = max(16, min(96, (int)($_POST['overlay_size'] ?? 34)));
            $stream['start_delay'] = max(3, min(300, (int)($_POST['start_delay'] ?? 15)));
            $stream['video_bitrate'] = panel_config('default_video_bitrate', '2200k');
        }

        if (!replace_stream($stream)) {
            throw new RuntimeException('Could not save streams JSON file.');
        }

        $ensure = cli_json(['ensure', $id]);
        if (empty($ensure['ok'])) {
            throw new RuntimeException('Stream saved, but service creation failed: ' . ($ensure['error'] ?? 'Unknown error'));
        }

        if (!empty($_POST['auto_start'])) {
            $start = cli_json(['start', $id]);
            panel_log('Create and start stream', ['id' => $id, 'type' => $type, 'ok' => $start['ok'] ?? false]);
            json_response(['ok' => true, 'message' => 'Stream created and started', 'stream' => ['id' => $id, 'name' => $name], 'start' => $start]);
        }

        panel_log('Create stream', ['id' => $id, 'type' => $type]);
        json_response(['ok' => true, 'message' => 'Stream created', 'stream' => ['id' => $id, 'name' => $name]]);
    }

    json_response(['ok' => false, 'error' => 'Unknown action'], 404);
} catch (Throwable $e) {
    panel_log('API error', ['action' => $action, 'error' => $e->getMessage()]);
    json_response(['ok' => false, 'error' => $e->getMessage()], 500);
}
