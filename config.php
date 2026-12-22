<?php
declare(strict_types=1);

define('APP_NAME', 'VirtualVPS Control Panel');
define('DATA_DIR', __DIR__ . '/data');
define('DB_PATH', DATA_DIR . '/vps.sqlite');
define('APP_PASSWORD', getenv('VPS_PANEL_PASSWORD') ?: '');

date_default_timezone_set('UTC');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Strict',
        'path' => '/',
    ]);
    session_start();
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function isAuthenticated(): bool
{
    return !empty($_SESSION['authenticated']);
}
