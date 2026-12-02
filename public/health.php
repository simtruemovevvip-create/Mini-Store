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
        'drive_private_folder_configured' => $privateDriveConfigured,
        'drive_uploads_configured' => $serviceAccountConfigured && $publicDriveConfigured && $privateDriveConfigured
    ],
    'time' => gmdate(DATE_ATOM)
], JSON_UNESCAPED_SLASHES);
