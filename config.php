<?php
declare(strict_types=1);

const PANEL_NAME = 'Stream Control Center';
const PANEL_USER_NAME = 'Hardik';
const PANEL_PASSWORD = 'change-this-password';

const PANEL_ROOT = __DIR__;
const DATA_DIR = PANEL_ROOT . '/data';
const LOG_DIR = PANEL_ROOT . '/logs';
const ASSET_DIR = PANEL_ROOT . '/assets';

const YOUTUBE_ROOT = '/opt/youtube-live';
const YOUTUBE_UPLOADS = YOUTUBE_ROOT . '/uploads';
const YOUTUBE_STREAMS = YOUTUBE_ROOT . '/streams';
const YOUTUBE_LOGS = YOUTUBE_ROOT . '/logs';

const STREAMS_FILE = DATA_DIR . '/streams.json';
const STORAGE_STATUS_FILE = DATA_DIR . '/storage_scan_status.json';
const STORAGE_RESULT_FILE = DATA_DIR . '/storage_scan_result.json';
const STORAGE_LARGE_FILES_FILE = DATA_DIR . '/storage_large_files.json';

const STORAGE_MAX_DEPTH = 2;
const STORAGE_LARGE_FILE_MIN_MB = 100;

const STORAGE_SKIP_PATHS = [
    '/proc', '/sys', '/dev', '/run', '/snap', '/tmp', '/mnt', '/media', '/lost+found'
];

const STORAGE_PROTECTED_PATHS = [
    '/', '/bin', '/sbin', '/lib', '/lib64', '/boot', '/etc', '/usr', '/usr/bin', '/usr/sbin',
    '/var/www/stream-panel', '/var/www/stream-panel/data', '/var/www/stream-panel/config.php',
    '/var/www/stream-panel/config.local.php'
];

const DELETE_ALLOWED_PREFIXES = [
    '/opt/youtube-live', '/var/log', '/var/cache/apt', '/tmp', '/home', '/root'
];

if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}
