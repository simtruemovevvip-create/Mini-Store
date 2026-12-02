<?php
declare(strict_types=1);

use Google\Client as GoogleClient;
use Google\Service\Sheets as GoogleServiceSheets;
use Google\Service\Drive as GoogleServiceDrive;

require_once dirname(__DIR__) . '/app/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store');

function api_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_input(): array
{
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($type, 'application/json')) {
        $raw = file_get_contents('php://input');
        if (strlen($raw) > 250000) throw new InvalidArgumentException('ข้อมูลตั้งค่ามีขนาดใหญ่เกินกำหนด');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }
    return $_POST;
}

function setup_google_id(string $value, string $kind): string
{
    $value = trim($value);
    if ($value === '') throw new InvalidArgumentException('กรุณาระบุ ' . $kind);
    if (preg_match('~/(?:spreadsheets/d|folders|file/d)/([A-Za-z0-9_-]+)~', $value, $m)) {
        $value = $m[1];
    }
    if (!preg_match('/^[A-Za-z0-9_-]{10,}$/', $value)) {
        throw new InvalidArgumentException($kind . ' ไม่ถูกต้อง กรุณาใส่ ID หรือ URL จาก Google');
    }
    return $value;
}

function setup_vercel_request(string $method, string $path, string $token, ?array $payload = null): array
{
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL ไม่พร้อมใช้งาน');
    $curl = curl_init('https://api.vercel.com' . $path);
    $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 35,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ];
    if ($payload !== null) {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) throw new RuntimeException('ไม่สามารถเตรียมข้อมูลส่งให้ Vercel ได้');
        $headers[] = 'Content-Type: application/json';
        $options[CURLOPT_HTTPHEADER] = $headers;
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $curlError = curl_error($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($response === false) throw new RuntimeException('เชื่อมต่อ Vercel API ไม่สำเร็จ: ' . $curlError);
    $data = json_decode((string)$response, true);
    if ($status < 200 || $status >= 300) {
        $apiMessage = (string)($data['error']['message'] ?? $data['message'] ?? '');
        $apiCode = (string)($data['error']['code'] ?? $data['code'] ?? '');
        $endpoint = (string)(parse_url($path, PHP_URL_PATH) ?: $path);
        if ($status === 401) {
            $message = 'Vercel Access Token ไม่ถูกต้อง หมดอายุ หรือถูกเพิกถอน';
        } elseif ($status === 403) {
            $message = 'Vercel ปฏิเสธสิทธิ์ (HTTP 403) ที่ ' . $endpoint . '. ตรวจสิทธิ์ Token และ Team';
        } elseif ($status === 404) {
            $message = 'Vercel API หา resource ไม่พบ (HTTP 404) ที่ ' . $endpoint .
                ($apiCode !== '' ? ' [' . $apiCode . ']' : '') .
                ($apiMessage !== '' ? ': ' . $apiMessage : '') .
                '. โปรเจกต์อาจมีอยู่ แต่ Token อาจไม่มีสิทธิ์ใน Team หรือ endpoint นี้ไม่พบ resource';
        } else {
            $message = $apiMessage !== '' ? $apiMessage : 'Vercel API ตอบกลับ HTTP ' . $status;
            $message .= ' (' . $endpoint . ')';
        }
        throw new RuntimeException($message);
    }
    return is_array($data) ? $data : [];
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

    if ($method === 'GET') {
        if (isset($_GET['private_slip'])) {
            $user = app_require_role(['admin']);
            $file = (new MarketplaceService())->privateSlip($user, (string)$_GET['private_slip']);
            header('Content-Type: ' . $file['mime']);
            header('Content-Disposition: inline; filename="payment-slip"');
            header('X-Content-Type-Options: nosniff');
            echo $file['data'];
            exit;
        }
        if ($action === 'init') {
            api_json([
                'ok'=>true,
                'csrf'=>app_csrf(),
                'user'=>app_user(),
                'drive_oauth_connected'=>!empty($_SESSION['google_drive_oauth']['refresh_token']),
                'platform'=>[
                    'name'=>AppConfig::get('PLATFORM_NAME','Mini Store'),
                    'currency'=>AppConfig::get('APP_CURRENCY','THB'),
                    'currency_symbol'=>AppConfig::get('APP_CURRENCY_SYMBOL','฿')
                ],
                'payment'=>[
                    'bank_name'=>AppConfig::get('PLATFORM_BANK_NAME',''),
                    'account_name'=>AppConfig::get('PLATFORM_BANK_ACCOUNT_NAME',''),
                    'account_no'=>AppConfig::get('PLATFORM_BANK_ACCOUNT_NO',''),
                    'promptpay_id'=>AppConfig::get('PLATFORM_PROMPTPAY_ID',''),
                    'qr_image_url'=>AppConfig::get('PLATFORM_QR_IMAGE_URL','')
                ]
            ]);
        }
        if ($action === 'setup-status') {
            $backend = strtolower((string)AppConfig::get('GOOGLE_SHEETS_BACKEND', 'google_api'));
            $serviceAccount = (string)AppConfig::get('GOOGLE_SERVICE_ACCOUNT_JSON', '');
            $serviceAccountReady = $serviceAccount !== '' && is_file($serviceAccount);
            $spreadsheetId = (string)AppConfig::get('GOOGLE_SPREADSHEET_ID', '');
            $appsScriptUrl = (string)AppConfig::get('GOOGLE_APPS_SCRIPT_URL', '');
            $appsScriptSecret = (string)AppConfig::get('GOOGLE_APPS_SCRIPT_SECRET', '');
            $appsScriptConfigured = $appsScriptUrl !== '' && strlen($appsScriptSecret) >= 32 && $spreadsheetId !== '';
            $databaseConfigured = $backend === 'apps_script'
                ? $appsScriptConfigured
                : ($serviceAccountReady && $spreadsheetId !== '');

            $driveBackend = strtolower((string)AppConfig::get('GOOGLE_DRIVE_BACKEND', $backend === 'apps_script' ? 'apps_script' : 'google_api'));
            $driveConfigured = $driveBackend === 'apps_script'
                ? $appsScriptConfigured
                : (
                    (string)AppConfig::get('DRIVE_PUBLIC_FOLDER_ID', '') !== '' &&
                    (string)AppConfig::get('DRIVE_PRIVATE_FOLDER_ID', '') !== '' &&
                    (
                        (string)AppConfig::get('GOOGLE_DRIVE_AUTH_MODE', 'service_account') === 'oauth'
                        ? (
                            (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_CLIENT_ID', '') !== '' &&
                            (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_CLIENT_SECRET', '') !== '' &&
                            (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_REFRESH_TOKEN', '') !== ''
                        )
                        : $serviceAccountReady
                    )
                );

            $hasUsers = false;
            $connectionOk = false;
            $connectionMessage = '';
            $bridgeInfo = [];
            if ($databaseConfigured) {
                try {
                    $db = app_store();
                    if ($backend === 'apps_script') {
                        $bridgeInfo = $db->ping();
                        $connectionOk = true;
                        $driveConfigured = $driveBackend === 'apps_script'
                            ? !empty($bridgeInfo['driveConfigured'])
                            : $driveConfigured;
                    } else {
                        $db->sheetTitles();
                        $connectionOk = true;
                    }
                    $hasUsers = count($db->all('Users')) > 0;
                } catch (Throwable $connectionError) {
                    $connectionMessage = 'เชื่อม Google ไม่สำเร็จ: ' . $connectionError->getMessage();
                }
            }

            $tokenReady = strlen((string)AppConfig::get('APP_SETUP_TOKEN', '')) >= 32;
            $missing = [];
            if ($backend === 'apps_script') {
                if (!$appsScriptUrl) $missing[] = 'GOOGLE_APPS_SCRIPT_URL';
                if (strlen($appsScriptSecret) < 32) $missing[] = 'GOOGLE_APPS_SCRIPT_SECRET (อย่างน้อย 32 ตัวอักษร)';
                if (!$spreadsheetId) $missing[] = 'GOOGLE_SPREADSHEET_ID';
                if ($driveBackend === 'apps_script' && $connectionOk && empty($bridgeInfo['driveConfigured'])) {
                    $missing[] = 'Apps Script Properties: MINI_STORE_DRIVE_PUBLIC_FOLDER_ID และ MINI_STORE_DRIVE_PRIVATE_FOLDER_ID';
                }
            } else {
                if (!$serviceAccountReady) $missing[] = 'GOOGLE_SERVICE_ACCOUNT_JSON';
                if (!$spreadsheetId) $missing[] = 'GOOGLE_SPREADSHEET_ID';
                if (!$driveConfigured) $missing[] = 'Google Drive credentials and folder IDs';
            }
            api_json(['ok'=>true,'data'=>[
                'sheets_backend'=>$backend,
                'drive_backend'=>$driveBackend,
                'configured'=>$connectionOk && $driveConfigured,
                'database_configured'=>$databaseConfigured,
                'database_connected'=>$connectionOk,
                'drive_configured'=>$driveConfigured,
                'missing'=>$missing,
                'connection_message'=>$connectionMessage,
                'spreadsheet_name'=>(string)($bridgeInfo['spreadsheetName'] ?? ''),
                'has_users'=>$hasUsers,
                'setup_token_configured'=>$tokenReady,
                'setup_available'=>!$hasUsers && $tokenReady && $connectionOk && $driveConfigured
            ]]);
        }
        if ($action === 'products') api_json(['ok'=>true,'data'=>(new MarketplaceService())->products($_GET)]);
        if ($action === 'categories') api_json(['ok'=>true,'data'=>(new MarketplaceService())->categories()]);
        api_json(['ok'=>false,'message'=>'ไม่พบ API endpoint'],404);
    }

    if ($method !== 'POST') api_json(['ok'=>false,'message'=>'Method not allowed'],405);
    $input = api_input();
    $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf'] ?? '');
    if (!hash_equals(app_csrf(), $csrf)) api_json(['ok'=>false,'message'=>'CSRF token ไม่ถูกต้อง กรุณาโหลดหน้าใหม่'],419);

    if ($action === 'driveOAuthStart') {
        $setupToken = (string)AppConfig::get('APP_SETUP_TOKEN', '');
        if (strlen($setupToken) < 32 || !hash_equals($setupToken, (string)($input['setup_token'] ?? ''))) {
            throw new DomainException('Setup Token ไม่ถูกต้อง กรุณาตรวจสอบ APP_SETUP_TOKEN ใน Vercel', 403);
        }
        $clientId = trim((string)($input['oauth_client_id'] ?? ''));
        $clientSecret = trim((string)($input['oauth_client_secret'] ?? ''));
        $baseUrl = rtrim(trim((string)($input['app_base_url'] ?? '')), '/');
        $parts = parse_url($baseUrl);
        if ($clientId === '' || $clientSecret === '' || !str_ends_with($clientId, '.apps.googleusercontent.com')) {
            throw new InvalidArgumentException('Google OAuth Client ID หรือ Client Secret ไม่ถูกต้อง');
        }
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || isset($parts['port'])) {
            throw new InvalidArgumentException('เว็บไซต์ต้องเปิดผ่าน HTTPS เพื่อเริ่ม Google OAuth');
        }
        $redirectUri = $baseUrl . '/google-drive-oauth.php';
        $state = bin2hex(random_bytes(32));
        $oauthClient = new GoogleClient();
        $oauthClient->setClientId($clientId);
        $oauthClient->setClientSecret($clientSecret);
        $oauthClient->setRedirectUri($redirectUri);
        $oauthClient->setScopes([
            GoogleServiceDrive::DRIVE,
            'https://www.googleapis.com/auth/userinfo.email'
        ]);
        $oauthClient->setAccessType('offline');
        $oauthClient->setPrompt('consent');
        $oauthClient->setState($state);
        $_SESSION['google_drive_oauth_pending'] = [
            'client_id'=>$clientId,
            'client_secret'=>$clientSecret,
            'redirect_uri'=>$redirectUri,
            'base_url'=>$baseUrl,
            'state'=>$state,
            'created_at'=>time()
        ];
        api_json(['ok'=>true,'data'=>['auth_url'=>$oauthClient->createAuthUrl(),'redirect_uri'=>$redirectUri]]);
    }

    if ($action === 'configureGoogle') {
        $setupToken = (string)AppConfig::get('APP_SETUP_TOKEN', '');
        if (strlen($setupToken) < 32 || !hash_equals($setupToken, (string)($input['setup_token'] ?? ''))) {
            throw new DomainException('Setup Token ไม่ถูกต้อง กรุณาตรวจสอบ APP_SETUP_TOKEN ใน Vercel', 403);
        }

        $vercelToken = trim((string)($input['vercel_token'] ?? ''));
        $serviceJson = trim((string)($input['google_service_account_json'] ?? ''));
        if (str_starts_with($serviceJson, "\xEF\xBB\xBF")) $serviceJson = substr($serviceJson, 3);
        if ($vercelToken === '' || strlen($vercelToken) < 20) throw new InvalidArgumentException('กรุณากรอก Vercel Access Token');
        if ($serviceJson === '' || strlen($serviceJson) > 150000) throw new InvalidArgumentException('กรุณาวาง Service Account JSON ให้ครบถ้วน (ไม่เกิน 150 KB)');

        $credentialData = json_decode($serviceJson, true);
        if (!is_array($credentialData) || ($credentialData['type'] ?? '') !== 'service_account'
            || empty($credentialData['client_email']) || empty($credentialData['private_key'])) {
            throw new InvalidArgumentException('Service Account JSON ไม่ถูกต้อง ต้องเป็นไฟล์ Key ของ Service Account จาก Google Cloud');
        }

        $spreadsheetId = setup_google_id((string)($input['spreadsheet_id'] ?? ''), 'Google Spreadsheet ID');
        $publicFolderId = setup_google_id((string)($input['drive_public_folder_id'] ?? ''), 'Drive Public Folder ID');
        $privateFolderId = setup_google_id((string)($input['drive_private_folder_id'] ?? ''), 'Drive Private Folder ID');
        if ($publicFolderId === $privateFolderId) throw new InvalidArgumentException('โฟลเดอร์รูปสินค้ากับโฟลเดอร์สลิปต้องเป็นคนละโฟลเดอร์');

        $projectId = (string)AppConfig::get('VERCEL_PROJECT_ID', '');
        $teamId = (string)AppConfig::get('VERCEL_TEAM_ID', '');
        $projectName = (string)AppConfig::get('VERCEL_PROJECT_NAME', 'mini-store');
        $gitOrg = (string)AppConfig::get('VERCEL_GIT_ORG', '');
        $gitRepo = (string)AppConfig::get('VERCEL_GIT_REPO', '');
        $gitBranch = (string)AppConfig::get('VERCEL_GIT_BRANCH', 'main');
        if ($projectId === '' || $teamId === '' || $gitOrg === '' || $gitRepo === '') {
            throw new RuntimeException('ยังไม่ได้กำหนดข้อมูลเชื่อมต่อโปรเจกต์ Vercel ให้ครบ');
        }

        // Do not call GET /v2/user here: scoped tokens may be valid for
        // team/project resources while the user-profile endpoint returns
        // "User not found". Verify the actual target resource instead.
        $projectPath = '/v1/projects/' . rawurlencode($projectId) . '?teamId=' . rawurlencode($teamId);
        $vercelProject = setup_vercel_request('GET', $projectPath, $vercelToken);
        if (($vercelProject['id'] ?? '') !== $projectId) {
            throw new RuntimeException('Token เข้าถึง Vercel API ได้ แต่ไม่สามารถยืนยัน Mini Store Project ID นี้ได้ กรุณาใช้ Access Token ที่มีสิทธิ์เข้าถึง Team และ Project นี้');
        }
        $projectAccountId = (string)($vercelProject['accountId'] ?? '');
        if ($projectAccountId !== '' && $projectAccountId !== $teamId) {
            throw new RuntimeException('Project นี้อยู่ภายใต้ Team ID คนละทีมกับค่าที่ตั้งไว้ กรุณาแก้ VERCEL_TEAM_ID ให้ตรงกับเจ้าของ Project');
        }

        @set_time_limit(180);
        $driveAuthMode = strtolower(trim((string)($input['drive_auth_mode'] ?? 'service_account')));
        if (!in_array($driveAuthMode, ['service_account','oauth'], true)) {
            throw new InvalidArgumentException('รูปแบบการเชื่อมต่อ Google Drive ไม่ถูกต้อง');
        }
        $oauthData = $_SESSION['google_drive_oauth'] ?? null;
        if ($driveAuthMode === 'oauth') {
            if (!is_array($oauthData) || empty($oauthData['refresh_token'])) {
                throw new InvalidArgumentException('กรุณากดเชื่อมต่อบัญชี Google Drive ด้วย OAuth ก่อนบันทึกการตั้งค่า');
            }
            if (!hash_equals((string)$oauthData['client_id'], trim((string)($input['oauth_client_id'] ?? '')))) {
                throw new InvalidArgumentException('OAuth Client ID ไม่ตรงกับบัญชี Google ที่เชื่อมต่อ กรุณาเชื่อมต่อใหม่');
            }
        }

        $credentialPath = sys_get_temp_dir() . '/mini-store-setup-' . bin2hex(random_bytes(12)) . '.json';
        try {
            if (file_put_contents($credentialPath, $serviceJson, LOCK_EX) === false) {
                throw new RuntimeException('ไม่สามารถสร้างไฟล์ Credential ชั่วคราวได้');
            }
            @chmod($credentialPath, 0600);

            // Sheets always uses the service account. Drive can use either a
            // Workspace Shared Drive (service account) or the owner's OAuth account.
            $googleClient = new GoogleClient();
            $googleClient->setApplicationName((string)AppConfig::get('PLATFORM_NAME', 'Mini Store'));
            $googleClient->setAuthConfig($credentialPath);
            $googleClient->setScopes([GoogleServiceSheets::SPREADSHEETS]);

            $sheetsApi = new GoogleServiceSheets($googleClient);
            $spreadsheet = $sheetsApi->spreadsheets->get($spreadsheetId, [
                'fields' => 'spreadsheetId,properties.title'
            ]);
            $spreadsheetTitle = (string)($spreadsheet->getProperties()->getTitle() ?? '');

            if ($driveAuthMode === 'oauth') {
                $driveClient = new GoogleClient();
                $driveClient->setApplicationName((string)AppConfig::get('PLATFORM_NAME', 'Mini Store'));
                $driveClient->setClientId((string)$oauthData['client_id']);
                $driveClient->setClientSecret((string)$oauthData['client_secret']);
                $driveClient->setRedirectUri((string)$oauthData['redirect_uri']);
                $driveClient->setScopes([GoogleServiceDrive::DRIVE]);
                $driveToken = $driveClient->fetchAccessTokenWithRefreshToken((string)$oauthData['refresh_token']);
                if (!is_array($driveToken) || empty($driveToken['access_token'])) {
                    throw new RuntimeException('Google Drive OAuth หมดอายุหรือถูกเพิกถอน กรุณากดเชื่อมต่อบัญชี Google อีกครั้ง');
                }
            } else {
                $driveClient = new GoogleClient();
                $driveClient->setApplicationName((string)AppConfig::get('PLATFORM_NAME', 'Mini Store'));
                $driveClient->setAuthConfig($credentialPath);
                $driveClient->setScopes([GoogleServiceDrive::DRIVE]);
            }

            $driveApi = new GoogleServiceDrive($driveClient);
            $folderFields = 'id,name,mimeType,trashed,driveId,capabilities(canAddChildren,canShare)';
            $publicFolder = $driveApi->files->get($publicFolderId, [
                'fields' => $folderFields,
                'supportsAllDrives' => true
            ]);
            $privateFolder = $driveApi->files->get($privateFolderId, [
                'fields' => $folderFields,
                'supportsAllDrives' => true
            ]);
            foreach ([$publicFolder, $privateFolder] as $folder) {
                if ($folder->getMimeType() !== 'application/vnd.google-apps.folder' || $folder->getTrashed()) {
                    throw new InvalidArgumentException('Google Drive ID ที่ระบุไม่ใช่โฟลเดอร์ที่ใช้งานได้');
                }
                $canAddChildren = $folder->getCapabilities()?->getCanAddChildren() ?? false;
                if (!$canAddChildren) {
                    throw new RuntimeException('บัญชี Google ที่เชื่อมต่อไม่มีสิทธิ์ Editor/Contributor ในโฟลเดอร์ Drive ที่เลือก');
                }
            }
            $publicCanShare = $publicFolder->getCapabilities()?->getCanShare() ?? false;
            if (!$publicCanShare) {
                throw new RuntimeException('บัญชี Google นี้ไม่มีสิทธิ์เปิดการแชร์รูปสินค้าแบบสาธารณะในโฟลเดอร์ Public กรุณาใช้ OAuth/Shared Drive ที่อนุญาตการแชร์ภายนอก หรือปรับนโยบาย Google Workspace');
            }
            if ($driveAuthMode === 'service_account') {
                if (!$publicFolder->getDriveId() || !$privateFolder->getDriveId()) {
                    throw new RuntimeException('Service Account ไม่มีพื้นที่เก็บไฟล์ใน My Drive ส่วนตัว กรุณาใช้โฟลเดอร์ใน Google Shared Drive หรือเปลี่ยนเป็นโหมดเชื่อมต่อ Google Drive ผ่าน OAuth');
                }
            }

            // Probe actual create/delete permission in both folders and verify
            // that product images can be shared publicly before saving settings.
            $probeData = 'Mini-Store temporary connection check. This file is removed immediately.';            $publicProbe = $driveApi->files->create(
                new \Google\Service\Drive\DriveFile([
                    'name' => '.mini-store-public-check-' . bin2hex(random_bytes(8)) . '.txt',
                    'mimeType' => 'text/plain',
                    'parents' => [$publicFolderId]
                ]),
                ['data'=>$probeData,'mimeType'=>'text/plain','uploadType'=>'multipart','fields'=>'id','supportsAllDrives'=>true]
            );
            $publicProbeId = (string)$publicProbe->getId();
            try {
                try {
                    $driveApi->permissions->create(
                        $publicProbeId,
                        new \Google\Service\Drive\Permission(['type'=>'anyone','role'=>'reader']),
                        ['fields'=>'id','supportsAllDrives'=>true]
                    );
                } catch (\Google\Service\Exception $shareError) {
                    throw new RuntimeException('Google Drive ไม่อนุญาตให้แชร์รูปสินค้าเป็นสาธารณะในโฟลเดอร์ Public นี้ กรุณาปรับนโยบายแชร์ภายนอกของ Google Workspace หรือเลือกบัญชี Drive ที่อนุญาต Anyone with the link');
                }
            } finally {
                try { $driveApi->files->delete($publicProbeId, ['supportsAllDrives'=>true]); } catch (Throwable $cleanupError) {
                    error_log('[Mini-Store setup] Could not remove temporary public Drive probe: ' . $cleanupError->getMessage());
                }
            }

            $privateProbe = $driveApi->files->create(
                new \Google\Service\Drive\DriveFile([
                    'name' => '.mini-store-private-check-' . bin2hex(random_bytes(8)) . '.txt',
                    'mimeType' => 'text/plain',
                    'parents' => [$privateFolderId]
                ]),
                ['data'=>$probeData,'mimeType'=>'text/plain','uploadType'=>'multipart','fields'=>'id','supportsAllDrives'=>true]
            );
            $privateProbeId = (string)$privateProbe->getId();
            try {
                // The private folder is intentionally never granted public access.
            } finally {
                try { $driveApi->files->delete($privateProbeId, ['supportsAllDrives'=>true]); } catch (Throwable $cleanupError) {
                    error_log('[Mini-Store setup] Could not remove temporary private Drive probe: ' . $cleanupError->getMessage());
                }
            }

            $schemaResult = MarketplaceSchema::ensure(new SheetsStore($spreadsheetId, $credentialPath));
        } catch (\Google\Service\Exception $googleError) {
            $googleCode = (int)$googleError->getCode();
            $googleMessage = strtolower($googleError->getMessage());
            if ($googleCode === 403 && (str_contains($googleMessage, 'accessnotconfigured') || str_contains($googleMessage, 'has not been used'))) {
                throw new RuntimeException('กรุณาเปิด Google Sheets API และ Google Drive API ใน Google Cloud Console ก่อน');
            }
            if ($googleCode === 403 && (str_contains($googleMessage, 'storagequotaexceeded') || str_contains($googleMessage, 'service accounts'))) {
                throw new RuntimeException('Service Account ไม่สามารถเป็นเจ้าของไฟล์ใน My Drive ได้ กรุณาใช้ Shared Drive หรือเลือก OAuth เพื่อเชื่อมต่อ Google Drive บัญชีของคุณ');
            }
            if ($googleCode === 403 || $googleCode === 404) {
                throw new RuntimeException('Google ปฏิเสธการเข้าถึง กรุณาตรวจสอบ ID และแชร์ Spreadsheet/Drive Folder ให้กับบัญชี Google ที่เลือกด้วยสิทธิ์ Editor');
            }
            throw new RuntimeException('ตรวจสอบ Google API ไม่สำเร็จ (HTTP ' . $googleCode . '): ' . $googleError->getMessage());
        } finally {
            if (is_file($credentialPath)) @unlink($credentialPath);
        }

        $appBaseUrl = rtrim(trim((string)($input['app_base_url'] ?? '')), '/');
        $baseParts = parse_url($appBaseUrl);
        if (!$baseParts || ($baseParts['scheme'] ?? '') !== 'https' || empty($baseParts['host'])
            || isset($baseParts['user']) || isset($baseParts['pass']) || isset($baseParts['query']) || isset($baseParts['fragment']) || isset($baseParts['port'])) {
            throw new InvalidArgumentException('URL หลักของเว็บไซต์ต้องเป็น HTTPS และไม่มี path ต่อท้าย');
        }

        $timezone = trim((string)($input['app_timezone'] ?? 'Asia/Yangon')) ?: 'Asia/Yangon';
        try { new DateTimeZone($timezone); } catch (Throwable $e) { throw new InvalidArgumentException('เขตเวลาไม่ถูกต้อง'); }
        $currency = strtoupper(trim((string)($input['app_currency'] ?? 'THB')));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) throw new InvalidArgumentException('รหัสสกุลเงินต้องเป็นตัวอักษรภาษาอังกฤษ 3 ตัว');
        $currencySymbol = trim((string)($input['app_currency_symbol'] ?? '฿')) ?: '฿';
        $platformName = trim((string)($input['platform_name'] ?? 'Mini Store')) ?: 'Mini Store';
        $gpPercent = (float)($input['default_gp_percent'] ?? 10);
        $minPayout = (float)($input['min_payout_amount'] ?? 100);
        if ($platformName === '' || mb_strlen($platformName) > 80 || $gpPercent < 0 || $gpPercent > 50 || $minPayout < 0) {
            throw new InvalidArgumentException('ชื่อแพลตฟอร์ม, GP หรือยอดถอนขั้นต่ำไม่ถูกต้อง');
        }

        $environment = [
            ['key'=>'GOOGLE_SERVICE_ACCOUNT_JSON','value'=>$serviceJson,'type'=>'sensitive','target'=>['production','preview'],'comment'=>'Google service account private key for Mini-Store'],
            ['key'=>'GOOGLE_SPREADSHEET_ID','value'=>$spreadsheetId,'type'=>'sensitive','target'=>['production','preview'],'comment'=>'Mini-Store primary Google Sheets database'],
            ['key'=>'DRIVE_PUBLIC_FOLDER_ID','value'=>$publicFolderId,'type'=>'sensitive','target'=>['production','preview'],'comment'=>'Mini-Store public product image folder'],
            ['key'=>'DRIVE_PRIVATE_FOLDER_ID','value'=>$privateFolderId,'type'=>'sensitive','target'=>['production','preview'],'comment'=>'Mini-Store private slips and documents folder']
        ];
        if ($driveAuthMode === 'oauth') {
            $environment[] = ['key'=>'GOOGLE_DRIVE_OAUTH_CLIENT_ID','value'=>(string)$oauthData['client_id'],'type'=>'sensitive','target'=>['production','preview'],'comment'=>'Google OAuth client id used for Drive storage'];
            $environment[] = ['key'=>'GOOGLE_DRIVE_OAUTH_CLIENT_SECRET','value'=>(string)$oauthData['client_secret'],'type'=>'sensitive','target'=>['production','preview'],'comment'=>'Google OAuth client secret used for Drive storage'];
            $environment[] = ['key'=>'GOOGLE_DRIVE_OAUTH_REFRESH_TOKEN','value'=>(string)$oauthData['refresh_token'],'type'=>'sensitive','target'=>['production','preview'],'comment'=>'Google OAuth refresh token used for Drive storage'];
        }

        $plainSettings = [
            'GOOGLE_DRIVE_AUTH_MODE' => $driveAuthMode,
            'APP_BASE_URL' => $appBaseUrl,
            'PLATFORM_NAME' => $platformName,
            'APP_TIMEZONE' => $timezone,
            'APP_CURRENCY' => $currency,
            'APP_CURRENCY_SYMBOL' => $currencySymbol,
            'DEFAULT_GP_PERCENT' => (string)$gpPercent,
            'MIN_PAYOUT_AMOUNT' => (string)$minPayout,
            'MAX_UPLOAD_BYTES' => '8388608',
            'UNPAID_ORDER_HOURS' => '24'
        ];
        foreach (['PLATFORM_BANK_NAME'=>'bank_name','PLATFORM_BANK_ACCOUNT_NAME'=>'bank_account_name',
                  'PLATFORM_BANK_ACCOUNT_NO'=>'bank_account_no','PLATFORM_PROMPTPAY_ID'=>'promptpay_id',
                  'PLATFORM_QR_IMAGE_URL'=>'qr_image_url'] as $envKey=>$inputKey) {
            $plainSettings[$envKey] = trim((string)($input[$inputKey] ?? ''));
        }
        foreach ($plainSettings as $key=>$value) {
            $environment[] = ['key'=>$key,'value'=>$value,'type'=>'plain','target'=>['production','preview','development']];
        }

        // The Vercel token is used only for this request; it is never written to storage or logs.
        unset($input['vercel_token']);
        $envPath = '/v10/projects/' . rawurlencode($projectId) . '/env?upsert=true&teamId=' . rawurlencode($teamId);
        $environmentSaved = 0;
        foreach ($environment as $environmentVariable) {
            try {
                setup_vercel_request('POST', $envPath, $vercelToken, $environmentVariable);
                $environmentSaved++;
            } catch (Throwable $environmentError) {
                throw new RuntimeException(
                    'บันทึก Environment Variables ได้ ' . $environmentSaved . ' จาก ' . count($environment) .
                    ' รายการ ก่อนเกิดข้อผิดพลาด: ' . $environmentError->getMessage()
                );
            }
        }
        unset($_SESSION['google_drive_oauth_pending']);
        if ($driveAuthMode === 'oauth') unset($_SESSION['google_drive_oauth']);

        $deployment = null;
        $deploymentError = '';
        try {
            $deploymentPath = '/v13/deployments?forceNew=1&skipAutoDetectionConfirmation=1&teamId=' . rawurlencode($teamId);
            $deployment = setup_vercel_request('POST', $deploymentPath, $vercelToken, [
                'name' => $projectName,
                'project' => $projectId,
                'target' => 'production',
                'gitSource' => ['type'=>'github','org'=>$gitOrg,'repo'=>$gitRepo,'ref'=>$gitBranch],
                'projectSettings' => ['framework'=>'container','rootDirectory'=>null,'outputDirectory'=>null]
            ]);
        } catch (Throwable $deployError) {
            $deploymentError = 'บันทึกค่าเชื่อมต่อสำเร็จ แต่สั่ง Deploy อัตโนมัติไม่สำเร็จ กรุณา Redeploy จาก Vercel Dashboard';
            error_log('[Mini-Store setup] Vercel deploy trigger failed: ' . $deployError->getMessage());
        }

        $deploymentUrl = (string)($deployment['url'] ?? $deployment['deployment']['url'] ?? '');
        api_json(['ok'=>true,'data'=>[
            'configured'=>true,
            'spreadsheet_name'=>$spreadsheetTitle,
            'service_account_email'=>(string)$credentialData['client_email'],
            'created_tabs'=>$schemaResult['created_tabs'] ?? [],
            'total_tabs'=>$schemaResult['total_tabs'] ?? 0,
            'environment_variables_saved'=>$environmentSaved,
            'deployment_triggered'=>$deploymentUrl !== '',
            'deployment_url'=>$deploymentUrl !== '' ? 'https://' . $deploymentUrl : '',
            'deployment_message'=>$deploymentError
        ]]);
    }

    if ($action === 'setupAdmin') {
        $setupToken = (string)AppConfig::get('APP_SETUP_TOKEN', '');
        if (strlen($setupToken) < 32) {
            throw new RuntimeException('ยังไม่ได้กำหนด APP_SETUP_TOKEN ใน Vercel Environment Variables');
        }
        if (!hash_equals($setupToken, (string)($input['setup_token'] ?? ''))) {
            throw new DomainException('Setup token ไม่ถูกต้อง', 403);
        }

        $email = strtolower(trim((string)($input['email'] ?? '')));
        $name = trim((string)($input['name'] ?? ''));
        $password = (string)($input['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($password) < 12) {
            throw new InvalidArgumentException('กรุณากรอกอีเมล ชื่อ และรหัสผ่านอย่างน้อย 12 ตัวอักษร');
        }

        $db = app_store();
        MarketplaceSchema::ensure($db);
        if (count($db->all('Users')) > 0) {
            throw new DomainException('ระบบถูกตั้งค่าแล้ว ไม่สามารถสร้างผู้ดูแลระบบเริ่มต้นซ้ำได้', 409);
        }

        $user = [
            'user_id' => bin2hex(random_bytes(10)),
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'name' => $name,
            'role' => 'admin',
            'status' => 'active',
            'created_at' => date(DATE_ATOM),
            'updated_at' => date(DATE_ATOM)
        ];
        $db->append('Users', $user);
        unset($user['password_hash']);
        app_session_regenerate();
        $_SESSION['user'] = $user;
        app_csrf();
        app_audit('initial_admin_created', 'user', $user['user_id']);
        api_json(['ok'=>true,'data'=>['user'=>$user,'csrf'=>app_csrf()]]);
    }

    $service = new MarketplaceService();
    switch ($action) {
        case 'register':
            api_json(['ok'=>true,'data'=>$service->register($input)]);
        case 'login':
            api_json(['ok'=>true,'data'=>$service->login($input)]);
        case 'logout':
            app_audit('logout','user',app_user()['user_id']??'');
            app_session_destroy();
            api_json(['ok'=>true]);
        case 'dashboard':
            api_json(['ok'=>true,'data'=>$service->dashboard(app_require_user())]);
        case 'saveProduct':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->saveProduct($user,$input,$_FILES['image']??null)]);
        case 'archiveProduct':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->archiveProduct($user,(string)($input['product_id']??''))]);
        case 'checkout':
            $user=app_require_role(['customer']);
            api_json(['ok'=>true,'data'=>$service->checkout($user,$input)]);
        case 'uploadSlip':
            $user=app_require_role(['customer']);
            api_json(['ok'=>true,'data'=>$service->uploadPaymentSlip($user,$input,$_FILES['slip']??null)]);
        case 'customerOrders':
            $user=app_require_role(['customer']);
            api_json(['ok'=>true,'data'=>$service->customerOrders($user)]);
        case 'vendorProducts':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->vendorProducts($user)]);
        case 'vendorOrders':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->vendorOrders($user)]);
        case 'vendorWallet':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->vendorWallet($user)]);
        case 'requestPayout':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->requestPayout($user,$input)]);
        case 'adminShops':
            app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->adminShops()]);
        case 'adminOrders':
            app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->adminOrders()]);
        case 'adminPayments':
            app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->adminPayments()]);
        case 'approvePayment':
            $user=app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->approvePayment($user,(string)($input['payment_id']??''))]);
        case 'adminPayouts':
            app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->adminPayouts()]);
        case 'reviewShop':
            $user=app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->reviewShop($user,(string)($input['shop_id']??''),filter_var($input['approve']??false,FILTER_VALIDATE_BOOLEAN),(float)($input['gp_percent']??10))]);
        case 'approvePayout':
            $user=app_require_role(['admin']);
            api_json(['ok'=>true,'data'=>$service->approvePayout($user,(string)($input['payout_id']??''),$_FILES['slip']??null)]);
        case 'updateShipment':
            $user=app_require_role(['vendor']);
            api_json(['ok'=>true,'data'=>$service->updateShipment($user,$input)]);
        case 'confirmReceipt':
            $user=app_require_role(['customer']);
            api_json(['ok'=>true,'data'=>$service->confirmReceipt($user,(string)($input['order_id']??''))]);
        case 'notifications':
            $user=app_require_user();
            api_json(['ok'=>true,'data'=>$service->notifications($user)]);
        default:
            api_json(['ok'=>false,'message'=>'ไม่พบ API endpoint'],404);
    }
} catch (DomainException $e) {
    $code=(int)$e->getCode();
    api_json(['ok'=>false,'message'=>$e->getMessage()],$code>=400&&$code<600?$code:400);
} catch (InvalidArgumentException $e) {
    api_json(['ok'=>false,'message'=>$e->getMessage()],422);
} catch (Throwable $e) {
    error_log('[Mini-Store API] '.$e);
    $rawMessage = $e->getMessage();
    if ($action === 'configureGoogle' || $action === 'driveOAuthStart') {
        // Setup handlers throw intentionally curated validation messages.
        // These are safe to return to the setup owner and are needed to fix permissions.
        $message = $rawMessage;
    } elseif (str_contains($rawMessage, 'Google Sheets configuration is missing.')) {
        $message = 'ยังไม่ได้เชื่อมฐานข้อมูล Google Sheets: กรุณาตั้งค่า GOOGLE_SERVICE_ACCOUNT_JSON และ GOOGLE_SPREADSHEET_ID ใน Vercel';
    } elseif (AppConfig::get('APP_DEBUG','false') === 'true') {
        $message = $rawMessage;
    } else {
        $message = 'เกิดข้อผิดพลาดภายในระบบ กรุณาตรวจสอบการตั้งค่าแล้วลองใหม่';
    }
    api_json(['ok'=>false,'message'=>$message],500);
}
