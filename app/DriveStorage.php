<?php
declare(strict_types=1);

use Google\\Client;
use Google\\Service\\Drive;
use Google\\Service\\Drive\\DriveFile;
use Google\\Service\\Drive\\Permission;

final class DriveStorage
{
    private ?Drive $api = null;
    private ?SheetsStore $appsScriptBridge = null;
    private bool $useAppsScript = false;
    private int $maxBytes;

    public function __construct()
    {
        $this->maxBytes = (int)AppConfig::get('MAX_UPLOAD_BYTES', '8388608');
        $backend = strtolower((string)AppConfig::get(
            'GOOGLE_DRIVE_BACKEND',
            AppConfig::get('GOOGLE_SHEETS_BACKEND', 'google_api') === 'apps_script' ? 'apps_script' : 'google_api'
        ));

        if ($backend === 'apps_script') {
            $this->useAppsScript = true;
            $this->appsScriptBridge = new SheetsStore();
            return;
        }

        $client = new Client();
        $client->setApplicationName(AppConfig::get('PLATFORM_NAME', 'Mini Store'));
        $client->setScopes([Drive::DRIVE]);

        $authMode = (string)AppConfig::get('GOOGLE_DRIVE_AUTH_MODE', 'service_account');
        if ($authMode === 'oauth') {
            $clientId = (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_CLIENT_ID', '');
            $clientSecret = (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_CLIENT_SECRET', '');
            $refreshToken = (string)AppConfig::get('GOOGLE_DRIVE_OAUTH_REFRESH_TOKEN', '');
            if ($clientId === '' || $clientSecret === '' || $refreshToken === '') {
                throw new RuntimeException('Google Drive OAuth credentials are incomplete. Reconnect the Google Drive account.');
            }
            $client->setClientId($clientId);
            $client->setClientSecret($clientSecret);
            $token = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            if (!is_array($token) || empty($token['access_token'])) {
                throw new RuntimeException('Google Drive OAuth token could not be refreshed. Reconnect the Google Drive account.');
            }
        } else {
            $keyFile = (string)AppConfig::get('GOOGLE_SERVICE_ACCOUNT_JSON', '');
            if ($keyFile === '' || !is_file($keyFile)) throw new RuntimeException('Google Drive service-account credentials are not configured.');
            $client->setAuthConfig($keyFile);
        }

        $this->api = new Drive($client);
    }

    public function upload(array $file, bool $private): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new InvalidArgumentException('กรุณาเลือกไฟล์ที่ถูกต้อง');
        }
        if ((int)$file['size'] < 1 || (int)$file['size'] > $this->maxBytes) {
            throw new InvalidArgumentException('ไฟล์มีขนาดเกินกำหนด');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new InvalidArgumentException('รองรับเฉพาะไฟล์ JPG, PNG และ WEBP');
        }

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '-', basename((string)$file['name']));
        $storedName = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '-' . $safeName;

        if ($this->useAppsScript) {
            $bytes = file_get_contents($file['tmp_name']);
            if ($bytes === false) throw new RuntimeException('อ่านไฟล์ที่อัปโหลดไม่สำเร็จ');
            $created = $this->appsScriptBridge->uploadDriveFile(
                $storedName,
                $mime,
                base64_encode($bytes),
                $private
            );
            return [
                'file_id' => (string)($created['fileId'] ?? ''),
                'name' => (string)($created['name'] ?? $storedName),
                'url' => $private ? '' : (string)($created['url'] ?? ''),
                'sha256' => hash_file('sha256', $file['tmp_name']),
                'mime' => $mime
            ];
        }

        $folderId = AppConfig::get($private ? 'DRIVE_PRIVATE_FOLDER_ID' : 'DRIVE_PUBLIC_FOLDER_ID');
        if (!$folderId) throw new RuntimeException('ยังไม่ได้กำหนด Google Drive folder ID');
        $metadata = new DriveFile([
            'name' => $storedName,
            'mimeType' => $mime,
            'parents' => [$folderId]
        ]);
        $created = $this->api->files->create($metadata, [
            'data' => file_get_contents($file['tmp_name']),
            'mimeType' => $mime,
            'uploadType' => 'multipart',
            'fields' => 'id,name,mimeType',
            'supportsAllDrives' => true
        ]);

        if (!$private) {
            $permission = new Permission(['type' => 'anyone', 'role' => 'reader']);
            $this->api->permissions->create($created->getId(), $permission, ['fields' => 'id', 'supportsAllDrives' => true]);
        }

        return [
            'file_id' => $created->getId(),
            'name' => $created->getName(),
            'url' => $private ? '' : 'https://drive.google.com/uc?export=view&id=' . rawurlencode($created->getId()),
            'sha256' => hash_file('sha256', $file['tmp_name']),
            'mime' => $mime
        ];
    }

    public function privateImage(string $fileId): array
    {
        if ($this->useAppsScript) {
            $file = $this->appsScriptBridge->privateDriveFile($fileId);
            $bytes = base64_decode((string)($file['base64'] ?? ''), true);
            if ($bytes === false) throw new RuntimeException('ได้รับไฟล์ส่วนตัวจาก Google Drive ไม่ถูกต้อง');
            return [
                'data' => $bytes,
                'mime' => (string)($file['mimeType'] ?? 'application/octet-stream')
            ];
        }

        $response = $this->api->files->get($fileId, ['alt' => 'media', 'supportsAllDrives' => true]);
        $body = $response->getBody();
        return ['data' => $body->getContents(), 'mime' => $body->getHeaderLine('Content-Type') ?: 'application/octet-stream'];
    }
}
