<?php

namespace Tests\Unit;

use App\Exceptions\IntegrationException;
use App\Services\Vault\GoogleServiceAccountAuth;
use App\Services\Vault\GoogleSheetsTransport;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Checks the exact HTTP requests sent to the Google Sheets API (no network). */
class GoogleSheetsTransportContractTest extends TestCase
{
    private function transport(): GoogleSheetsTransport
    {
        $auth = new class(null) extends GoogleServiceAccountAuth
        {
            public function accessToken(string $scope): string
            {
                return 'test-token';
            }
        };

        return new GoogleSheetsTransport($auth, ['PRIVATE_PLAYERS' => 'SHEET123']);
    }

    #[Test] public function delete_row_clears_the_matching_row_with_a_json_object_body(): void
    {
        Http::fake([
            'sheets.googleapis.com/v4/spreadsheets/SHEET123/values/PRIVATE_PLAYERS%21A%3AA' => Http::response(['values' => [['record_id'], ['aaa'], ['bbb']]]),
            'sheets.googleapis.com/v4/spreadsheets/SHEET123/values/*:clear' => function (Request $r) {
                return $r->body() === '{}' ? Http::response(['clearedRange' => 'x']) : Http::response(['error' => ['message' => 'Invalid JSON payload']], 400);
            },
        ]);
        $this->transport()->deleteRow('PRIVATE_PLAYERS', 'bbb');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/values/PRIVATE_PLAYERS%21A3%3AZ3:clear')
            && $r->body() === '{}'
            && $r->hasHeader('Authorization', 'Bearer test-token'));
    }

    #[Test] public function delete_of_a_missing_row_sends_no_clear(): void
    {
        Http::fake(['*' => Http::response(['values' => [['record_id'], ['aaa']]])]);
        $this->transport()->deleteRow('PRIVATE_PLAYERS', 'zzz');
        Http::assertSentCount(1);
    }

    #[Test] public function upsert_appends_new_rows_and_updates_existing_rows_as_raw_values(): void
    {
        Http::fake(['*' => Http::response(['values' => [['record_id'], ['aaa']]])]);
        $t = $this->transport();
        $t->upsertRow('PRIVATE_PLAYERS', 'new1', ['new1', '=cmd()']);
        $t->upsertRow('PRIVATE_PLAYERS', 'aaa', ['aaa', 'x']);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), ':append?valueInputOption=RAW')
            && $r['values'] === [['new1', '=cmd()']]);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_contains($r->url(), 'PRIVATE_PLAYERS%21A2%3AB2?valueInputOption=RAW')
            && $r['values'] === [['aaa', 'x']]);
    }

    #[Test] public function google_error_message_is_reported(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Requested entity was not found.']], 404)]);
        try {
            $this->transport()->readAll('PRIVATE_PLAYERS');
            $this->fail('expected exception');
        } catch (IntegrationException $e) {
            $this->assertStringContainsString('HTTP 404', $e->getMessage());
            $this->assertStringContainsString('Requested entity was not found', $e->getMessage());
        }
    }
}
