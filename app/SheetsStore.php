<?php
declare(strict_types=1);

use Google\Client;
use Google\Service\Sheets;
use Google\Service\Sheets\BatchUpdateSpreadsheetRequest;
use Google\Service\Sheets\ValueRange;

final class SheetsStore
{
    private Sheets $api;
    private string $spreadsheetId;

    public function __construct(?string $spreadsheetId = null, ?string $keyFile = null)
    {
        $this->spreadsheetId = $spreadsheetId ?? (string) AppConfig::get('GOOGLE_SPREADSHEET_ID', '');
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

    public function sheetTitles(): array
    {
        $spreadsheet = $this->api->spreadsheets->get($this->spreadsheetId);
        $titles = [];
        foreach ($spreadsheet->getSheets() ?? [] as $sheet) {
            $titles[] = $sheet->getProperties()->getTitle();
        }
        return $titles;
    }

    public function batchUpdateSpreadsheet(array $requests): void
    {
        $body = new BatchUpdateSpreadsheetRequest(['requests' => $requests]);
        $this->api->spreadsheets->batchUpdate($this->spreadsheetId, $body);
    }

    public function rawValues(string $sheet, string $range): array
    {
        $result = $this->api->spreadsheets_values->get(
            $this->spreadsheetId,
            $this->quoteSheet($sheet) . '!' . $range
        );
        return $result->getValues() ?? [];
    }

    public function writeValues(string $sheet, string $range, array $rows): void
    {
        $body = new ValueRange(['values' => $rows]);
        $this->api->spreadsheets_values->update(
            $this->spreadsheetId,
            $this->quoteSheet($sheet) . '!' . $range,
            $body,
            ['valueInputOption' => 'RAW']
        );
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
        $values = $this->rawValues($sheet, 'A:ZZ');
        if (!$values) return false;
        $headers = array_map('strval', array_shift($values));
        foreach ($values as $offset => $row) {
            $record = [];
            foreach ($headers as $i => $header) $record[$header] = $row[$i] ?? '';
            if ((string)($record[$idColumn] ?? '') !== $id) continue;
            foreach ($changes as $key => $value) {
                if (!in_array($key, $allowed, true)) continue;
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
