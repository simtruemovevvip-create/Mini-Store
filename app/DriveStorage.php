<?php
declare(strict_types=1);

use Google\Client;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\Permission;

final class DriveStorage
{
    private Drive $api;
    private int $maxBytes;

    public function __construct()
    {
        $keyFile = (string)AppConfig::get('GOOGLE_SERVICE_ACCOUNT_JSON', '');
        if ($keyFile === '' || !is_file($keyFile)) throw new RuntimeException('Google Drive credentials are not configured.');
        $client = new Client();
        $client->setApplicationName(AppConfig::get('PLATFORM_NAME', 'Mini Store'));
        $client->setAuthConfig($keyFile);
        $client->setScopes([Drive::DRIVE]);
        $this->api = new Drive($client);
        $this->maxBytes = (int)AppConfig::get('MAX_UPLOAD_BYTES', '8388608');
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
        $folderId = AppConfig::get($private ? 'DRIVE_PRIVATE_FOLDER_ID' : 'DRIVE_PUBLIC_FOLDER_ID');
        if (!$folderId) throw new RuntimeException('ยังไม่ได้กำหนด Google Drive folder ID');

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '-', basename((string)$file['name']));
        $metadata = new DriveFile([
            'name' => date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '-' . $safeName,
            'mimeType' => $mime,
            'parents' => [$folderId]
        ]);
        $created = $this->api->files->create($metadata, [
            'data' => file_get_contents($file['tmp_name']),
            'mimeType' => $mime,
            'uploadType' => 'multipart',
            'fields' => 'id,name,mimeType'
        ]);

        if (!$private) {
            $permission = new Permission(['type' => 'anyone', 'role' => 'reader']);
            $this->api->permissions->create($created->getId(), $permission, ['fields' => 'id']);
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
        $response = $this->api->files->get($fileId, ['alt' => 'media']);
        $body = $response->getBody();
        return ['data' => $body->getContents(), 'mime' => $body->getHeaderLine('Content-Type') ?: 'application/octet-stream'];
    }
}
