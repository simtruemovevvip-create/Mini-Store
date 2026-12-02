<?php
declare(strict_types=1);

use Dotenv\Dotenv;

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
Dotenv::createImmutable($root)->safeLoad();
date_default_timezone_set(AppConfig::get('APP_TIMEZONE', 'Asia/Yangon'));

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('mini_store_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => filter_var(AppConfig::get('SESSION_SECURE', 'true'), FILTER_VALIDATE_BOOLEAN),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

final class AppConfig
{
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? getenv($key);
        return ($value === false || $value === null || $value === '') ? $default : (string)$value;
    }

    public static function root(): string { return dirname(__DIR__); }
}

require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/SheetsStore.php';
require_once __DIR__ . '/DriveStorage.php';
require_once __DIR__ . '/MarketplaceService.php';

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
