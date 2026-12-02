<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$sessionSecret = (string)(getenv('APP_SESSION_SECRET') ?: '');
$sheetsBackend = strtolower(trim((string)(getenv('GOOGLE_SHEETS_BACKEND') ?: 'google_api')));
$driveBackend = strtolower(trim((string)(getenv('GOOGLE_DRIVE_BACKEND') ?: ($sheetsBackend === 'apps_script' ? 'apps_script' : 'google_api'))));
$serviceAccount = trim((string)(getenv('GOOGLE_SERVICE_ACCOUNT_JSON') ?: ''));
$serviceAccountConfigured = $serviceAccount !== '' && (
    str_starts_with($serviceAccount, '{') || is_file($serviceAccount)
);
$spreadsheetConfigured = trim((string)(getenv('GOOGLE_SPREADSHEET_ID') ?: '')) !== '';
$appsScriptUrl = trim((string)(getenv('GOOGLE_APPS_SCRIPT_URL') ?: ''));
$appsScriptSecret = (string)(getenv('GOOGLE_APPS_SCRIPT_SECRET') ?: '');
$appsScriptConfigured = $appsScriptUrl !== '' && strlen($appsScriptSecret) >= 32 && $spreadsheetConfigured;
$databaseConfigured = $sheetsBackend === 'apps_script'
    ? $appsScriptConfigured
    : ($serviceAccountConfigured && $spreadsheetConfigured);
$driveAuthMode = trim((string)(getenv('GOOGLE_DRIVE_AUTH_MODE') ?: 'service_account'));
$driveOAuthConfigured = $driveAuthMode !== 'oauth' || (
    trim((string)(getenv('GOOGLE_DRIVE_OAUTH_CLIENT_ID') ?: '')) !== ''
    && trim((string)(getenv('GOOGLE_DRIVE_OAUTH_CLIENT_SECRET') ?: '')) !== ''
    && trim((string)(getenv('GOOGLE_DRIVE_OAUTH_REFRESH_TOKEN') ?: '')) !== ''
);
$legacyDriveConfigured = trim((string)(getenv('DRIVE_PUBLIC_FOLDER_ID') ?: '')) !== ''
    && trim((string)(getenv('DRIVE_PRIVATE_FOLDER_ID') ?: '')) !== ''
    && $driveOAuthConfigured
    && ($driveAuthMode === 'oauth' || $serviceAccountConfigured);
$driveUploadsConfigured = $driveBackend === 'apps_script' ? $appsScriptConfigured : $legacyDriveConfigured;

echo json_encode([
    'ok' => true,
    'app' => 'Mini-Store',
    'runtime' => 'PHP',
    'php_version' => PHP_VERSION,
    'configuration' => [
        'session_secret_configured' => strlen($sessionSecret) >= 32,
        'sheets_backend' => $sheetsBackend,
        'google_service_account_configured' => $serviceAccountConfigured,
        'apps_script_configured' => $appsScriptConfigured,
        'spreadsheet_id_configured' => $spreadsheetConfigured,
        'database_configured' => $databaseConfigured,
        'drive_backend' => $driveBackend,
        'drive_uploads_configured' => $driveUploadsConfigured
    ],
    'time' => gmdate(DATE_ATOM)
], JSON_UNESCAPED_SLASHES);
