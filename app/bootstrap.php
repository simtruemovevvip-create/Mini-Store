<?php
declare(strict_types=1);

use Dotenv\Dotenv;

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
Dotenv::createImmutable($root)->safeLoad();

final class AppConfig
{
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? getenv($key);
        return ($value === false || $value === null || $value === '') ? $default : (string)$value;
    }

    public static function root(): string { return dirname(__DIR__); }
}

date_default_timezone_set(AppConfig::get('APP_TIMEZONE', 'Asia/Yangon'));

// Vercel containers are stateless and can scale horizontally. Use an encrypted,
// self-contained cookie session there; use normal PHP sessions on cPanel/VM hosting.
$GLOBALS['APP_COOKIE_SESSION'] = (getenv('VERCEL') === '1' || AppConfig::get('SESSION_DRIVER', '') === 'cookie');
$GLOBALS['APP_DESTROY_SESSION'] = false;

$cookieOptions = [
    'expires' => time() + 43200,
    'path' => '/',
    'secure' => filter_var(AppConfig::get('SESSION_SECURE', 'true'), FILTER_VALIDATE_BOOLEAN) || !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
];

if ($GLOBALS['APP_COOKIE_SESSION']) {
    $secret = AppConfig::get('APP_SESSION_SECRET', '');
    if (strlen($secret) < 32) {
        throw new RuntimeException('Set APP_SESSION_SECRET to a random secret of at least 32 characters in Vercel Environment Variables.');
    }
    $_SESSION = [];
    $cookie = (string)($_COOKIE['mini_store_session'] ?? '');
    if ($cookie !== '') {
        $raw = base64_decode(strtr($cookie, '-_', '+/'), true);
        if ($raw !== false && strlen($raw) > 28) {
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $ciphertext = substr($raw, 28);
            $key = hash('sha256', $secret, true);
            $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'mini-store-session-v1');
            $payload = $plain !== false ? json_decode($plain, true) : null;
            if (is_array($payload) && (int)($payload['exp'] ?? 0) > time() && is_array($payload['data'] ?? null)) {
                $_SESSION = $payload['data'];
            }
        }
    }
    register_shutdown_function(static function () use ($cookieOptions, $secret): void {
        if (!empty($GLOBALS['APP_DESTROY_SESSION'])) {
            setcookie('mini_store_session', '', array_merge($cookieOptions, ['expires' => time() - 3600]));
            return;
        }
        $payload = json_encode(['exp'=>time()+43200, 'data'=>$_SESSION], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) return;
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($payload, 'aes-256-gcm', hash('sha256', $secret, true), OPENSSL_RAW_DATA, $iv, $tag, 'mini-store-session-v1');
        if ($ciphertext === false) return;
        $encoded = rtrim(strtr(base64_encode($iv.$tag.$ciphertext), '+/', '-_'), '=');
        setcookie('mini_store_session', $encoded, $cookieOptions);
    });
} else {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('mini_store_session');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/',
            'secure' => $cookieOptions['secure'], 'httponly' => true, 'samesite' => 'Lax'
        ]);
        session_start();
    }
}

// Accept a service-account JSON document from a Vercel Secret Environment Variable,
// while still supporting a credential file path on conventional PHP hosting.
$credential = AppConfig::get('GOOGLE_SERVICE_ACCOUNT_JSON', '');
if ($credential !== '' && str_starts_with(ltrim($credential), '{')) {
    $credentialPath = sys_get_temp_dir() . '/mini-store-sa-' . hash('sha256', $credential) . '.json';
    if (!is_file($credentialPath)) {
        if (file_put_contents($credentialPath, $credential, LOCK_EX) === false) {
            throw new RuntimeException('Cannot write temporary Google service-account credentials.');
        }
        @chmod($credentialPath, 0600);
    }
    $_ENV['GOOGLE_SERVICE_ACCOUNT_JSON'] = $credentialPath;
}

require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/SheetsStore.php';
require_once __DIR__ . '/DriveStorage.php';
require_once __DIR__ . '/MarketplaceService.php';

function app_session_regenerate(): void
{
    if (!empty($GLOBALS['APP_COOKIE_SESSION'])) {
        $_SESSION['_session_nonce'] = bin2hex(random_bytes(16));
        return;
    }
    session_regenerate_id(true);
}

function app_session_destroy(): void
{
    $_SESSION = [];
    if (!empty($GLOBALS['APP_COOKIE_SESSION'])) {
        $GLOBALS['APP_DESTROY_SESSION'] = true;
        return;
    }
    session_destroy();
}

function app_store(): SheetsStore
{
    static $store;
    return $store ??= new SheetsStore();
}

function app_drive(): DriveStorage
{
    static $drive;
    return $drive ??= new DriveStorage();
}

function app_user(): ?array { return $_SESSION['user'] ?? null; }

function app_require_user(): array
{
    $user = app_user();
    if (!$user) throw new DomainException('กรุณาเข้าสู่ระบบก่อน', 401);
    if (($user['status'] ?? '') !== 'active') throw new DomainException('บัญชียังไม่พร้อมใช้งาน', 403);
    return $user;
}

function app_require_role(array $roles): array
{
    $user = app_require_user();
    if (!in_array($user['role'] ?? '', $roles, true)) throw new DomainException('ไม่มีสิทธิ์ดำเนินการ', 403);
    return $user;
}

function app_csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function app_audit(string $action, string $type = '', string $id = '', array $details = []): void
{
    try {
        app_store()->append('AuditLogs', [
            'log_id' => bin2hex(random_bytes(12)),
            'user_id' => app_user()['user_id'] ?? '',
            'action' => $action,
            'entity_type' => $type,
            'entity_id' => $id,
            'details_json' => $details,
            'created_at' => date(DATE_ATOM)
        ]);
    } catch (Throwable $e) {
        error_log('Audit log error: ' . $e->getMessage());
    }
}
