<?php
declare(strict_types=1);

use Google\\Client;
use Google\\Service\\Sheets;
use Google\\Service\\Sheets\\BatchUpdateSpreadsheetRequest;
use Google\\Service\\Sheets\\ValueRange;

final class SheetsStore
{
    private ?Sheets $api = null;
    private string $spreadsheetId;
    private bool $useAppsScript = false;
    private string $appsScriptUrl = '';
    private string $appsScriptSecret = '';

    public function __construct(?string $spreadsheetId = null, ?string $keyFile = null)
    {
        $this->spreadsheetId = $spreadsheetId ?? (string) AppConfig::get('GOOGLE_SPREADSHEET_ID', '');
        $backend = strtolower((string)AppConfig::get('GOOGLE_SHEETS_BACKEND', 'google_api'));

        if ($backend === 'apps_script') {
            $this->useAppsScript = true;
            $this->appsScriptUrl = trim((string)AppConfig::get('GOOGLE_APPS_SCRIPT_URL', ''));
            $this->appsScriptSecret = (string)AppConfig::get('GOOGLE_APPS_SCRIPT_SECRET', '');
            if ($this->spreadsheetId === '' || $this->appsScriptSecret === '' || strlen($this->appsScriptSecret) < 32) {
                throw new RuntimeException('Google Apps Script database settings are incomplete. Set GOOGLE_SPREADSHEET_ID, GOOGLE_APPS_SCRIPT_URL and GOOGLE_APPS_SCRIPT_SECRET.');
            }
            $parts = parse_url($this->appsScriptUrl);
            if (!$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'script.google.com'
                || !str_contains((string)($parts['path'] ?? ''), '/macros/s/') || !str_ends_with((string)($parts['path'] ?? ''), '/exec')) {
                throw new RuntimeException('GOOGLE_APPS_SCRIPT_URL must be the deployed Google Apps Script Web App URL ending in /exec.');
            }
            return;
        }

        $keyFile = $keyFile ?? (string) AppConfig::get('GOOGLE_SERVICE_ACCOUNT_JSON', '');
        if ($this->spreadsheetId === '' || $keyFile === '' || !is_file($keyFile)) {
            throw new RuntimeException('Google Sheets configuration is missing.');
        }
        $client = new Client();
        $client->setApplicationName(AppConfig::get('PLATFORM_NAME', 'Mini Store'));
        $client->setAuthConfig($keyFile);
        $client->setScopes([Sheets::SPREADSHEETS]);
        $this->api = new Sheets($client);
    }

    private function rpc(string $action, array $data = []): array
    {
        if (!$this->useAppsScript || $this->appsScriptUrl === '') {
            throw new LogicException('Apps Script bridge is not enabled.');
        }
        if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL is required for the Google Apps Script connection.');

        $payloadData = [
            'action' => $action,
            'spreadsheetId' => $this->spreadsheetId,
            'timestamp' => time(),
            'nonce' => bin2hex(random_bytes(16)),
            'data' => $data
        ];
        $payload = json_encode($payloadData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) throw new RuntimeException('Could not encode Apps Script request.');
        $envelope = json_encode([
            'payload' => $payload,
            'signature' => hash_hmac('sha256', $payload, $this->appsScriptSecret)
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($envelope === false) throw new RuntimeException('Could not sign Apps Script request.');

        $curl = curl_init($this->appsScriptUrl);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $envelope,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 50,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);
        $response = curl_exec($curl);
        $curlError = curl_error($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($response === false) throw new RuntimeException('Google Apps Script request failed: ' . $curlError);
        $result = json_decode((string)$response, true);
        if ($status < 200 || $status >= 300 || !is_array($result)) {
            $preview = trim(strip_tags(substr((string)$response, 0, 300)));
            throw new RuntimeException('Google Apps Script returned an invalid response (HTTP ' . $status . '). ' . $preview);
        }
        if (empty($result['ok'])) {
            $message = (string)($result['message'] ?? 'Unknown Apps Script error.');
            throw new RuntimeException('Google Apps Script: ' . $message);
        }
        $value = $result['data'] ?? [];
        return is_array($value) ? $value : ['value' => $value];
    }

    public function ping(): array
    {
        return $this->rpc('ping');
    }

    public function sheetTitles(): array
    {
        if ($this->useAppsScript) return array_values(array_map('strval', $this->rpc('sheetTitles')));
        $spreadsheet = $this->api->spreadsheets->get($this->spreadsheetId);
        $titles = [];
        foreach ($spreadsheet->getSheets() ?? [] as $sheet) $titles[] = $sheet->getProperties()->getTitle();
        return $titles;
    }

    public function batchUpdateSpreadsheet(array $requests): void
    {
        if ($this->useAppsScript) {
            $this->rpc('batchUpdateSpreadsheet', ['requests' => $requests]);
            return;
        }
        $body = new BatchUpdateSpreadsheetRequest(['requests' => $requests]);
        $this->api->spreadsheets->batchUpdate($this->spreadsheetId, $body);
    }

    public function rawValues(string $sheet, string $range): array
    {
        if ($this->useAppsScript) {
            $result = $this->rpc('rawValues', ['sheet' => $sheet, 'range' => $range]);
            return array_values($result);
        }
        $result = $this->api->spreadsheets_values->get(
            $this->spreadsheetId,
            $this->quoteSheet($sheet) . '!' . $range
        );
        return $result->getValues() ?? [];
    }

    public function writeValues(string $sheet, string $range, array $rows): void
    {
        if ($this->useAppsScript) {
            $this->rpc('writeValues', ['sheet' => $sheet, 'range' => $range, 'rows' => $rows]);
            return;
        }
        $body = new ValueRange(['values' => $rows]);
        $this->api->spreadsheets_values->update(
            $this->spreadsheetId,
            $this->quoteSheet($sheet) . '!' . $range,
            $body,
            ['valueInputOption' => 'RAW']
        );
    }

    public function uploadDriveFile(string $name, string $mimeType, string $base64, bool $private): array
    {
        return $this->rpc('uploadDriveFile', [
            'name' => $name,
            'mimeType' => $mimeType,
            'base64' => $base64,
            'private' => $private
        ]);
    }

    public function privateDriveFile(string $fileId): array
    {
        return $this->rpc('privateDriveFile', ['fileId' => $fileId]);
    }

    public function all(string $sheet): array
    {
        $values = $this->rawValues($sheet, 'A:ZZ');
        if (!$values) return [];
        $headers = array_map('strval', array_shift($values));
        $records = [];
        foreach ($values as $row) {
            if ($row === []) continue;
            $record = [];
            foreach ($headers as $i => $header) $record[$header] = $row[$i] ?? '';
            $records[] = $record;
        }
        return $records;
    }

    public function find(string $sheet, string $column, string $value): ?array
    {
        foreach ($this->all($sheet) as $record) {
            if ((string)($record[$column] ?? '') === $value) return $record;
        }
        return null;
    }

    public function append(string $sheet, array $record): void
    {
        $schemaHeaders = MarketplaceSchema::TABLES[$sheet] ?? null;
        if (!$schemaHeaders) throw new InvalidArgumentException('Unknown sheet: ' . $sheet);
        $headerRows = $this->rawValues($sheet, 'A1:ZZ1');
        $headers = $headerRows[0] ?? $schemaHeaders;
        $row = [];
        foreach ($headers as $header) {
            $value = $record[(string)$header] ?? '';
            $row[] = is_array($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : (string)$value;
        }
        if ($this->useAppsScript) {
            $this->rpc('appendValues', ['sheet' => $sheet, 'rows' => [$row]]);
            return;
        }
        $body = new ValueRange(['values' => [$row]]);
        $this->api->spreadsheets_values->append(
            $this->spreadsheetId,
            $this->quoteSheet($sheet) . '!A:ZZ',
            $body,
            ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']
        );
    }

    public function updateById(string $sheet, string $idColumn, string $id, array $changes): bool
    {
        $allowed = MarketplaceSchema::TABLES[$sheet] ?? [];
        if (!in_array($idColumn, $allowed, true)) throw new InvalidArgumentException('Invalid update key.');
        $filteredChanges = [];
        foreach ($changes as $key => $value) {
            if (in_array($key, $allowed, true)) $filteredChanges[$key] = $value;
        }
        if ($this->useAppsScript) {
            $result = $this->rpc('updateById', [
                'sheet' => $sheet, 'idColumn' => $idColumn, 'id' => $id, 'changes' => $filteredChanges
            ]);
            return !empty($result['updated']);
        }

        $values = $this->rawValues($sheet, 'A:ZZ');
        if (!$values) return false;
        $headers = array_map('strval', array_shift($values));
        foreach ($values as $offset => $row) {
            $record = [];
            foreach ($headers as $i => $header) $record[$header] = $row[$i] ?? '';
            if ((string)($record[$idColumn] ?? '') !== $id) continue;
            foreach ($filteredChanges as $key => $value) {
                $record[$key] = is_array($value)
                    ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : (string)$value;
            }
            $ordered = [];
            foreach ($headers as $header) $ordered[] = $record[$header] ?? '';
            $this->writeValues($sheet, 'A' . ($offset + 2), [$ordered]);
            return true;
        }
        return false;
    }

    private function quoteSheet(string $sheet): string
    {
        return "'" . str_replace("'", "''", $sheet) . "'";
    }
}
