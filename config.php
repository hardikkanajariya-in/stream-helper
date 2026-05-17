<?php
/**
 * Stream Panel configuration.
 * Create config.local.php to override these values.
 */

$panelConfig = [
    'app_name' => 'Stream Panel',
    'owner_name' => 'Hardik',
    'panel_password' => 'change-me-hardik',
    'session_name' => 'STREAM_PANEL_SESSION',
    'data_dir' => __DIR__ . '/data',
    'logs_dir' => __DIR__ . '/logs',
    'streams_file' => __DIR__ . '/data/streams.json',
    'metrics_file' => __DIR__ . '/data/metrics-cache.json',
    'panel_log_file' => __DIR__ . '/logs/panel.log',
    'engine_dir' => '/opt/stream-panel',
    'engine_uploads_dir' => '/opt/stream-panel/uploads',
    'engine_streams_dir' => '/opt/stream-panel/streams',
    'engine_logs_dir' => '/opt/stream-panel/logs',
    'rtmp_url' => 'rtmp://a.rtmp.youtube.com/live2',
    'poll_interval_ms' => 2000,
    'max_upload_mb' => 2048,
    'default_width' => 1280,
    'default_height' => 720,
    'default_video_bitrate' => '2200k',
    'default_audio_bitrate' => '128k',
];

$localConfigFile = __DIR__ . '/config.local.php';
if (file_exists($localConfigFile)) {
    $localConfig = require $localConfigFile;
    if (is_array($localConfig)) {
        $panelConfig = array_replace_recursive($panelConfig, $localConfig);
    }
}

function panel_config(?string $key = null, mixed $default = null): mixed
{
    global $panelConfig;
    if ($key === null) {
        return $panelConfig;
    }
    return $panelConfig[$key] ?? $default;
}
