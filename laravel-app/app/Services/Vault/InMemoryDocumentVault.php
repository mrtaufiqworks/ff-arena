<?php

namespace App\Services\Vault;

/** Test double for isolated automated tests only. */
class InMemoryDocumentVault implements DocumentVault
{
    public array $files = [];

    public function put(string $documentId, string $encryptedBytes): string
    {
        $this->files['mem-'.$documentId] = $encryptedBytes;

        return 'mem-'.$documentId;
    }

    public function get(string $providerRef): string
    {
        return $this->files[$providerRef] ?? throw new \App\Exceptions\IntegrationException('missing', false);
    }

    public function delete(string $providerRef): void
    {
        unset($this->files[$providerRef]);
    }

    public function health(): array
    {
        return ['ok' => true, 'detail' => 'in-memory'];
    }

    public function driverName(): string
    {
        return 'memory';
    }
}
