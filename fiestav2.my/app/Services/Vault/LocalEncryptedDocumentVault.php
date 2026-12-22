<?php

namespace App\Services\Vault;

use App\Exceptions\IntegrationException;

class LocalEncryptedDocumentVault implements DocumentVault
{
    public function __construct(private readonly string $basePath) {}

    public function put(string $documentId, string $encryptedBytes): string
    {
        if (! preg_match('/^[A-Za-z0-9\-]{1,64}$/', $documentId)) {
            throw new IntegrationException('Invalid document id', false);
        }
        if (! is_dir($this->basePath) && ! @mkdir($this->basePath, 0700, true)) {
            throw new IntegrationException('Document vault path not writable', false);
        }
        $name = $documentId.'.ffenc';
        if (file_put_contents($this->basePath.'/'.$name, $encryptedBytes, LOCK_EX) === false) {
            throw new IntegrationException('Document write failed');
        }

        return $name;
    }

    public function get(string $providerRef): string
    {
        $p = $this->basePath.'/'.basename($providerRef);
        if (! is_file($p)) {
            throw new IntegrationException('Document not found', false);
        }

        return (string) file_get_contents($p);
    }

    public function delete(string $providerRef): void
    {
        $p = $this->basePath.'/'.basename($providerRef);
        if (is_file($p)) {
            unlink($p);
        }
    }

    public function health(): array
    {
        $ok = is_dir($this->basePath) ? is_writable($this->basePath) : @mkdir($this->basePath, 0700, true);

        return ['ok' => (bool) $ok, 'detail' => $ok ? 'Local encrypted document store writable' : 'Document path not writable'];
    }

    public function driverName(): string
    {
        return 'local_encrypted';
    }
}
