<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$sessionSecret = (string)(getenv('APP_SESSION_SECRET') ?: '');
$serviceAccount = trim((string)(getenv('GOOGLE_SERVICE_ACCOUNT_JSON') ?: ''));
$serviceAccountConfigured = $serviceAccount !== '' && (
    str_starts_with($serviceAccount, '{') || is_file($serviceAccount)
);
$spreadsheetConfigured = trim((string)(getenv('GOOGLE_SPREADSHEET_ID') ?: '')) !== '';
$publicDriveConfigured = trim((string)(getenv('DRIVE_PUBLIC_FOLDER_ID') ?: '')) !== '';
$privateDriveConfigured = trim((string)(getenv('DRIVE_PRIVATE_FOLDER_ID') ?: '')) !== '';
$driveAuthMode = trim((string)(getenv('GOOGLE_DRIVE_AUTH_MODE') ?: 'service_account'));
$driveOAuthConfigured = $driveAuthMode !== 'oauth' || (
    trim((string)(getenv('GOOGLE_DRIVE_OAUTH_CLIENT_ID') ?: '')) !== ''
    && trim((string)(getenv('GOOGLE_DRIVE_OAUTH_CLIENT_SECRET') ?: '')) !== ''
    && trim((string)(getenv('GOOGLE_DRIVE_OAUTH_REFRESH_TOKEN') ?: '')) !== ''
);

echo json_encode([
    'ok' => true,
    'app' => 'Mini-Store',
    'runtime' => 'PHP',
    'php_version' => PHP_VERSION,
    'configuration' => [
        'session_secret_configured' => strlen($sessionSecret) >= 32,
        'google_service_account_configured' => $serviceAccountConfigured,
        'spreadsheet_id_configured' => $spreadsheetConfigured,
        'database_configured' => $serviceAccountConfigured && $spreadsheetConfigured,
        'drive_public_folder_configured' => $publicDriveConfigured,
        'drive_auth_mode' => $driveAuthMode,
        'drive_oauth_credentials_configured' => $driveOAuthConfigured,
        'drive_public_folder_configured' => $publicDriveConfigured,
        'drive_private_folder_configured' => $privateDriveConfigured,
        'drive_uploads_configured' => $publicDriveConfigured && $privateDriveConfigured && $driveOAuthConfigured && ($driveAuthMode === 'oauth' || $serviceAccountConfigured)
    ],
    'time' => gmdate(DATE_ATOM)
], JSON_UNESCAPED_SLASHES);
