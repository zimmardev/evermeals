<?php
declare(strict_types=1);

$configPath = dirname(__DIR__) . '/config/config.php';
if (!is_file($configPath)) {
    throw new RuntimeException('Application configuration is missing.');
}

$config = require $configPath;
if (!is_array($config) || !isset($config['db'], $config['app'])) {
    throw new RuntimeException('Application configuration is invalid.');
}

ini_set('display_errors', '0');
error_reporting(E_ALL);
$applicationDirectory = realpath(dirname(__DIR__));
$restrictedPublicLayout = basename(dirname(__DIR__)) === '_private'
    || (bool) ($config['app']['private_storage_in_public'] ?? false);
if ($restrictedPublicLayout) {
    if ($applicationDirectory === false || basename($applicationDirectory) !== '_private') {
        throw new RuntimeException('Restricted application directory is not configured correctly.');
    }
    $publicDirectory = realpath(dirname($applicationDirectory));
    if ($publicDirectory !== false) {
        $config['app']['private_dir'] = $applicationDirectory;
        $config['app']['public_dir'] = $publicDirectory;
        $config['app']['upload_dir'] = $applicationDirectory . '/storage/uploads';
        $config['app']['log_dir'] = null;
    }
} else {
    $publicDirectory = realpath((string) ($config['app']['public_dir'] ?? ''));
}
if ($publicDirectory === false) {
    throw new RuntimeException(
        $restrictedPublicLayout
            ? 'Document root next to the restricted _private directory could not be found.'
            : 'Application private paths are not configured.'
    );
}

if ($restrictedPublicLayout) {
    $privateDirectory = realpath((string) ($config['app']['private_dir'] ?? ''));
    $denyFile = $privateDirectory === false ? false : $privateDirectory . DIRECTORY_SEPARATOR . '.htaccess';
    $denyRules = $denyFile !== false && is_file($denyFile) ? file_get_contents($denyFile) : false;
    if ($privateDirectory === false
        || basename($privateDirectory) !== '_private'
        || dirname($privateDirectory) !== $publicDirectory
        || !is_string($denyRules)
        || !str_contains($denyRules, 'Require all denied')) {
        throw new RuntimeException('Restricted private directory is not protected.');
    }
} else {
    $logDirectory = (string) ($config['app']['log_dir'] ?? '');
    if ($logDirectory === '') {
        throw new RuntimeException('Application log path is not configured.');
    }
    if (!is_dir($logDirectory) && !mkdir($logDirectory, 0700, true) && !is_dir($logDirectory)) {
        throw new RuntimeException('Application log directory is unavailable.');
    }
    $realLogDirectory = realpath($logDirectory);
    if ($realLogDirectory === false
        || str_starts_with($realLogDirectory . DIRECTORY_SEPARATOR, $publicDirectory . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Application logs must be outside the web directory.');
    }
    $logFile = $realLogDirectory . DIRECTORY_SEPARATOR . 'evermeals.log';
    if ((!is_file($logFile) && !touch($logFile)) || !chmod($realLogDirectory, 0700) || !chmod($logFile, 0600)) {
        throw new RuntimeException('Application log permissions are not secure.');
    }
    ini_set('log_errors', '1');
    ini_set('error_log', $logFile);
}

if ($restrictedPublicLayout) {
    ini_set('log_errors', '1');
}

$uploadDirectory = (string) ($config['app']['upload_dir'] ?? '');
if ($uploadDirectory === '') {
    throw new RuntimeException('Application upload path is not configured.');
}
if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0700, true) && !is_dir($uploadDirectory)) {
    throw new RuntimeException('Application upload directory is unavailable.');
}
$realUploadDirectory = realpath($uploadDirectory);
if ($realUploadDirectory === false || !is_writable($realUploadDirectory)) {
    throw new RuntimeException('Application upload directory is not writable.');
}
if ($restrictedPublicLayout) {
    if (!str_starts_with(
        $realUploadDirectory . DIRECTORY_SEPARATOR,
        $privateDirectory . DIRECTORY_SEPARATOR
    )) {
        throw new RuntimeException('Restricted uploads must remain under the protected private directory.');
    }
    if (!chmod($realUploadDirectory, 0700)) {
        throw new RuntimeException('Restricted upload permissions are not secure.');
    }
} elseif (str_starts_with($realUploadDirectory . DIRECTORY_SEPARATOR, $publicDirectory . DIRECTORY_SEPARATOR)) {
    throw new RuntimeException('Application uploads must be outside the web directory.');
} elseif (!chmod($realUploadDirectory, 0700)) {
    throw new RuntimeException('Application upload permissions are not secure.');
}
date_default_timezone_set((string) ($config['app']['timezone'] ?? 'UTC'));

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $secureCookies = (bool) ($config['app']['secure_cookies'] ?? true)
        || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureCookies,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO
{
    static $pdo;
    global $config;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $settings = $config['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $settings['host'],
        $settings['port'],
        $settings['database'],
        $settings['charset']
    );

    try {
        $pdo = new PDO($dsn, $settings['username'], $settings['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (Throwable $exception) {
        error_log('Evermeals database connection failed: ' . $exception->getMessage());
        throw new RuntimeException('Die Datenbank ist derzeit nicht erreichbar.');
    }
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        throw new RuntimeException('Das Formular ist abgelaufen. Bitte lade die Seite neu.');
    }
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($message) ? $message : null;
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}
