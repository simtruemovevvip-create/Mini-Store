<?php
declare(strict_types=1);

use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleServiceDrive;

require_once dirname(__DIR__) . '/app/bootstrap.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$pending = $_SESSION['google_drive_oauth_pending'] ?? null;
if (!is_array($pending) || (int)($pending['created_at'] ?? 0) < time() - 900) {
    unset($_SESSION['google_drive_oauth_pending']);
    http_response_code(400);
    exit('Google Drive connection request expired. Return to setup and try again.');
}

$baseUrl = (string)($pending['base_url'] ?? '');
$redirectBack = $baseUrl . '/setup.php';

if (isset($_GET['error'])) {
    unset($_SESSION['google_drive_oauth_pending']);
    header('Location: ' . $redirectBack . '?drive_oauth=denied', true, 303);
    exit;
}

$state = (string)($_GET['state'] ?? '');
$expectedState = (string)($pending['state'] ?? '');
if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
    unset($_SESSION['google_drive_oauth_pending']);
    http_response_code(403);
    exit('Invalid Google OAuth state. Return to setup and try again.');
}

$code = (string)($_GET['code'] ?? '');
if ($code === '') {
    unset($_SESSION['google_drive_oauth_pending']);
    header('Location: ' . $redirectBack . '?drive_oauth=error', true, 303);
    exit;
}

try {
    $client = new GoogleClient();
    $client->setClientId((string)$pending['client_id']);
    $client->setClientSecret((string)$pending['client_secret']);
    $client->setRedirectUri((string)$pending['redirect_uri']);
    $client->setScopes([
        GoogleServiceDrive::DRIVE,
        'https://www.googleapis.com/auth/userinfo.email'
    ]);
    $token = $client->fetchAccessTokenWithAuthCode($code);
    if (!is_array($token) || !empty($token['error'])) {
        throw new RuntimeException('Google OAuth token exchange failed');
    }
    $refreshToken = (string)($token['refresh_token'] ?? '');
    if ($refreshToken === '') {
        throw new RuntimeException('Google did not return an offline refresh token. Revoke this app from your Google Account and connect again.');
    }

    $_SESSION['google_drive_oauth'] = [
        'client_id'=>(string)$pending['client_id'],
        'client_secret'=>(string)$pending['client_secret'],
        'refresh_token'=>$refreshToken,
        'redirect_uri'=>(string)$pending['redirect_uri'],
        'connected_at'=>time()
    ];
    unset($_SESSION['google_drive_oauth_pending']);
    app_session_regenerate();

    header('Location: ' . $redirectBack . '?drive_oauth=connected', true, 303);
    exit;
} catch (Throwable $e) {
    error_log('[Mini-Store Google OAuth] ' . $e->getMessage());
    unset($_SESSION['google_drive_oauth_pending']);
    header('Location: ' . $redirectBack . '?drive_oauth=error', true, 303);
    exit;
}
