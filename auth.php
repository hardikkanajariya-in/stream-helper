<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function panel_password(): string
{
    if (defined('LOCAL_PANEL_PASSWORD')) {
        return (string) constant('LOCAL_PANEL_PASSWORD');
    }
    return PANEL_PASSWORD;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['panel_logged_in']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: /login.php');
        exit;
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_csrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        json_response(['ok' => false, 'error' => 'Invalid CSRF token'], 403);
    }
}
