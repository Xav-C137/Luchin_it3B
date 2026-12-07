<?php
session_start();

$autoload = __DIR__ . '/../vendor/autoload.php';

if (is_file($autoload)) {
    require_once $autoload;
}

if (class_exists('Dotenv\Dotenv')) {
    $dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
    $dotenv->safeLoad();
}

/**
 * Read configuration from the environment, falling back to a default.
 */
$env = static function (string $key, string $default = ''): string {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

    return ($value === false || $value === null) ? $default : (string) $value;
};

// APP_URL must be an absolute URL (scheme + host + optional path). Without a
// scheme the value is treated as a relative link by the browser, so every
// generated link/redirect resolves against the current directory and breaks.
$appUrl = trim($env('APP_URL', 'https://ics-dev.io/ewfactor'));

if ($appUrl === '') {
    $appUrl = 'https://ics-dev.io/ewfactor';
}

if (!preg_match('#^https?://#i', $appUrl)) {
    $appUrl = ltrim($appUrl, '/');
    $appHost = strtolower(strtok($appUrl, '/:'));

    // Keep local development on http; everything else defaults to https.
    $appScheme = in_array($appHost, ['localhost', '127.0.0.1', '::1'], true) ? 'http' : 'https';
    $appUrl = $appScheme . '://' . $appUrl;
}

define('BASE_URL', rtrim($appUrl, '/'));

define('DB_HOST', $env('DB_HOST', 'ftp.ics-dev.io'));
define('DB_NAME', $env('DB_NAME', 'u442411629_ew_db'));
define('DB_USER', $env('DB_USER', 'u442411629_dev_ew')); 
define('DB_PASS', $env('DB_PASS', '+G8Qc48FuIVY'));

    // ---- Google OAuth ----

define('GOOGLE_CLIENT_ID',     $_ENV['GOOGLE_CLIENT_ID']     ?? '');
define('GOOGLE_CLIENT_SECRET', $_ENV['GOOGLE_CLIENT_SECRET'] ?? '');
define('GOOGLE_REDIRECT_URI',  $_ENV['GOOGLE_REDIRECT_URI']  ?? BASE_URL . '/auth/google-callback.php');


// 30 minutes of inactivity before a session is closed.
define('SESSION_TIMEOUT', 1800);

require_once(__DIR__ . '/../functions/activity.php');
require_once(__DIR__ . '/../functions/auth.php');
require_once(__DIR__ . '/../functions/redirect.php');
require_once(__DIR__ . '/../functions/sessions.php');
require_once(__DIR__ . '/../functions/csrf.php');
require_once(__DIR__ . '/../functions/csv.php');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
