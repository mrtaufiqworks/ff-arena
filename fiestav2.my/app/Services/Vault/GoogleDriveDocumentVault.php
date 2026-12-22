<?php

namespace App\Services\Vault;

use App\Exceptions\IntegrationException;
use Illuminate\Support\Facades\Http;

/**
 * Google Drive v3 storage using the organiser's OAuth refresh token (spec §4):
 * service accounts have no personal Drive quota, so files are owned by the
 * organiser's account. Files are uploaded already encrypted and never shared.
 */
class GoogleDriveDocumentVault implements DocumentVault
{
    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id';
    private const FILES = 'https://www.googleapis.com/drive/v3/files/';

    public function __construct(private readonly GoogleOAuthTokenStore $tokens, private readonly ?string $folderId) {}

    public function put(string $documentId, string $encryptedBytes): string
    {
        $boundary = 'ff'.bin2hex(random_bytes(12));
        $meta = ['name' => $documentId.'.ffenc', 'mimeType' => 'application/octet-stream',
            'appProperties' => ['ff_document_id' => $documentId]];
        if ($this->folderId) {
            $meta['parents'] = [$this->folderId];
        }
        // Idempotency: reuse an existing upload for the same document ID.
        if ($existing = $this->findByDocumentId($documentId)) {
            return $existing;
        }
        $body = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n".json_encode($meta)
            ."\r\n--{$boundary}\r\nContent-Type: application/octet-stream\r\n\r\n".$encryptedBytes."\r\n--{$boundary}--";
        $res = $this->http()->withBody($body, "multipart/related; boundary={$boundary}")->post(self::UPLOAD);
        $this->check($res, 'upload');

        return (string) $res->json('id');
    }

    public function get(string $providerRef): string
    {
        $res = $this->http()->get(self::FILES.rawurlencode($providerRef).'?alt=media');
        $this->check($res, 'download');

        return $res->body();
    }

    public function delete(string $providerRef): void
    {
        $res = $this->http()->delete(self::FILES.rawurlencode($providerRef));
        if ($res->status() !== 404) {
            $this->check($res, 'delete');
        }
    }

    public function health(): array
    {
        try {
            $res = $this->http()->get('https://www.googleapis.com/drive/v3/about?fields=storageQuota,user(emailAddress)');
            $this->check($res, 'about');
            $q = $res->json('storageQuota', []);

            return ['ok' => true, 'detail' => sprintf('Drive reachable. Used %s of %s bytes.', $q['usage'] ?? '?', $q['limit'] ?? 'unlimited')];
        } catch (IntegrationException $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    public function driverName(): string
    {
        return 'google_drive';
    }

    private function findByDocumentId(string $documentId): ?string
    {
        $q = "appProperties has { key='ff_document_id' and value='".addslashes($documentId)."' } and trashed=false";
        $res = $this->http()->get(self::FILES, ['q' => $q, 'fields' => 'files(id)', 'spaces' => 'drive']);
        $this->check($res, 'search');

        return $res->json('files.0.id');
    }

    private function http()
    {
        return Http::withToken($this->tokens->accessToken())->timeout(config('ffarena.google.http_timeout'));
    }

    private function check($res, string $op): void
    {
        if (! $res->successful()) {
            $detail = mb_substr(preg_replace('/\s+/', ' ', (string) $res->json('error.message', '')), 0, 160);
            throw new IntegrationException("Google Drive {$op} failed (HTTP {$res->status()})".($detail !== '' ? ": {$detail}" : '').'.', $res->serverError() || $res->status() === 429);
        }
    }
}
