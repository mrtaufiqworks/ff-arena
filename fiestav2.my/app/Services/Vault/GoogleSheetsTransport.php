<?php

namespace App\Services\Vault;

use App\Exceptions\IntegrationException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Google Sheets API v4 transport (spec §5.1).
 * - Writes use valueInputOption=RAW so untrusted text is never parsed as a formula.
 * - Rows are located by the stable record ID in column A, never by row number.
 * - A per-sheet lock serialises find-then-write so retries cannot create duplicates.
 */
class GoogleSheetsTransport implements SheetTransport
{
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';
    private const BASE = 'https://sheets.googleapis.com/v4/spreadsheets/';

    /** @param array<string,?string> $spreadsheets sheet name => spreadsheet ID */
    public function __construct(private readonly GoogleServiceAccountAuth $auth, private readonly array $spreadsheets) {}

    public function upsertRow(string $sheet, string $recordId, array $cells): void
    {
        $lock = Cache::lock('ff:sheet-lock:'.$sheet, 60);
        if (! $lock->block(20)) {
            throw new IntegrationException('Vault sheet busy, will retry.');
        }
        try {
            $row = $this->findRowNumber($sheet, $recordId);
            $lastCol = $this->col(count($cells));
            if ($row !== null) {
                $range = rawurlencode("{$sheet}!A{$row}:{$lastCol}{$row}");
                $this->check($this->client()->put($this->url($sheet)."/values/{$range}?valueInputOption=RAW", [
                    'range' => "{$sheet}!A{$row}:{$lastCol}{$row}", 'majorDimension' => 'ROWS', 'values' => [$cells],
                ]), 'update');
            } else {
                $range = rawurlencode("{$sheet}!A1");
                $this->check($this->client()->post($this->url($sheet)."/values/{$range}:append?valueInputOption=RAW&insertDataOption=INSERT_ROWS", [
                    'majorDimension' => 'ROWS', 'values' => [$cells],
                ]), 'append');
            }
        } finally {
            $lock->release();
        }
    }

    public function readRows(string $sheet, array $recordIds): array
    {
        $want = array_flip($recordIds);
        $range = rawurlencode("{$sheet}!A2:Z");
        $res = $this->check($this->client()->get($this->url($sheet)."/values/{$range}?valueRenderOption=UNFORMATTED_VALUE"), 'read');
        $out = [];
        foreach ($res->json('values', []) as $row) {
            $id = (string) ($row[0] ?? '');
            if ($id !== '' && isset($want[$id])) {
                $out[$id] = array_map('strval', $row);
            }
        }

        return $out;
    }

    public function readAll(string $sheet): array
    {
        $range = rawurlencode("{$sheet}!A2:Z");
        $res = $this->check($this->client()->get($this->url($sheet)."/values/{$range}?valueRenderOption=UNFORMATTED_VALUE"), 'read');
        $out = [];
        foreach ($res->json('values', []) as $row) {
            $id = (string) ($row[0] ?? '');
            if ($id !== '') {
                $out[$id] = array_map('strval', $row);
            }
        }

        return $out;
    }

    public function deleteRow(string $sheet, string $recordId): void
    {
        $row = $this->findRowNumber($sheet, $recordId);
        if ($row === null) {
            return;
        }
        $range = rawurlencode("{$sheet}!A{$row}:Z{$row}");
        // The API requires a JSON object body ({}); an empty array ([]) is rejected with HTTP 400.
        $this->check($this->client()->withBody('{}', 'application/json')->post($this->url($sheet)."/values/{$range}:clear"), 'clear');
    }

    public function initialise(array $schema): void
    {
        foreach ($schema as $sheet => $def) {
            $meta = $this->check($this->client()->get($this->url($sheet).'?fields=sheets.properties.title'), 'metadata');
            $titles = collect($meta->json('sheets', []))->pluck('properties.title')->all();
            if (! in_array($sheet, $titles, true)) {
                $this->check($this->client()->post($this->url($sheet).':batchUpdate', [
                    'requests' => [['addSheet' => ['properties' => ['title' => $sheet]]]],
                ]), 'addSheet');
            }
            $range = rawurlencode("{$sheet}!A1");
            $this->check($this->client()->put($this->url($sheet)."/values/{$range}?valueInputOption=RAW", [
                'range' => "{$sheet}!A1", 'majorDimension' => 'ROWS', 'values' => [$def['columns']],
            ]), 'header');
        }
    }

    public function health(): array
    {
        try {
            foreach (array_keys(VaultSchema::SHEETS) as $sheet) {
                $this->check($this->client()->get($this->url($sheet).'?fields=spreadsheetId'), 'health');
            }

            return ['ok' => true, 'detail' => 'All vault spreadsheets reachable'];
        } catch (IntegrationException $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    public function driverName(): string
    {
        return 'google_sheets';
    }

    private function findRowNumber(string $sheet, string $recordId): ?int
    {
        $range = rawurlencode("{$sheet}!A:A");
        $res = $this->check($this->client()->get($this->url($sheet)."/values/{$range}"), 'lookup');
        foreach ($res->json('values', []) as $i => $row) {
            if (($row[0] ?? null) === $recordId) {
                return $i + 1;
            }
        }

        return null;
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->auth->accessToken(self::SCOPE))
            ->acceptJson()->timeout(config('ffarena.google.http_timeout'));
    }

    private function url(string $sheet): string
    {
        $id = $this->spreadsheets[$sheet] ?? null;
        if (! $id) {
            throw new IntegrationException("Spreadsheet for {$sheet} is not configured.", false);
        }

        return self::BASE.rawurlencode($id);
    }

    private function check(Response $res, string $op): Response
    {
        if ($res->successful()) {
            return $res;
        }
        $retryable = $res->serverError() || $res->status() === 429;
        // Google's own error text (e.g. "Unable to parse range") helps diagnosis; it never contains vault data.
        $detail = mb_substr(preg_replace('/\s+/', ' ', (string) $res->json('error.message', '')), 0, 160);
        throw new IntegrationException("Google Sheets {$op} failed (HTTP {$res->status()})".($detail !== '' ? ": {$detail}" : '').'.', $retryable);
    }

    private function col(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m).$s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }
}
