<?php

namespace App\Services\Integration;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\IntegrationException;
use App\Models\PrivateDocument;
use App\Services\Crypto\AeadCipher;
use App\Services\Crypto\Fingerprinter;
use App\Services\Uploads\FileInspector;
use App\Services\Vault\DocumentVault;
use Illuminate\Http\UploadedFile;

/**
 * Private document lifecycle (spec §5.3, §26.5):
 * validate → sanitise → encrypt → stage outside web root → deliver to vault
 * via outbox → serve only through authorised controller routes.
 */
class DocumentService
{
    public function __construct(
        private readonly DocumentVault $vault,
        private readonly FileInspector $inspector,
        private readonly Fingerprinter $fp,
    ) {}

    /**
     * @param  list<string>  $allowed  e.g. ['pdf','jpg','png']
     */
    public function stage(UploadedFile $file, string $tournamentId, string $ownerType, string $ownerId, string $kind, array $allowed, ?string $uploadedBy, bool $isPhoto = false): PrivateDocument
    {
        $inspected = $this->inspector->inspect($file, $allowed, $isPhoto);
        $bytes = $inspected['bytes'];

        $doc = new PrivateDocument;
        $doc->forceFill([
            'tournament_id' => $tournamentId,
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
            'kind' => $kind,
            'mime' => $inspected['mime'],
            'size_bytes' => strlen($bytes),
            'content_fp' => $this->fp->fileContent($bytes),
            'sync_status' => 'PENDING',
            'verification_status' => 'PENDING',
            'uploaded_by' => $uploadedBy,
        ]);
        $doc->id = $doc->newUniqueId();
        $doc->staging_name = $doc->id.'.ffenc';

        $dir = config('ffarena.uploads.staging_path');
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true)) {
            throw new BusinessRuleException(__('errors.upload_storage'));
        }
        $enc = AeadCipher::forPurpose('file')->encryptBinary($bytes, 'doc|'.$doc->id);
        if (file_put_contents($dir.'/'.$doc->staging_name, $enc, LOCK_EX) === false) {
            throw new BusinessRuleException(__('errors.upload_storage'));
        }
        $doc->save();

        return $doc;
    }

    /** Outbox handler: move staged ciphertext into the configured document vault. */
    public function deliverStaged(string $documentId, string $ownerCode, string $originalFilename): void
    {
        $doc = PrivateDocument::find($documentId) ?? throw new IntegrationException('Document record missing', false);
        if ($doc->vault_ref && ! $doc->staging_name) {
            return; // already delivered (idempotent)
        }
        $path = config('ffarena.uploads.staging_path').'/'.$doc->staging_name;
        if (! is_file($path)) {
            throw new IntegrationException('Staged file missing', false);
        }
        $ref = $this->vault->put($doc->id, (string) file_get_contents($path));
        $doc->forceFill([
            'vault_driver' => $this->vault->driverName(),
            'vault_ref' => AeadCipher::forPurpose('data')->encrypt($ref, 'docref|'.$doc->id),
            'sync_status' => 'SYNCED',
        ])->save();

        app(\App\Services\Vault\PrivateDataStore::class)->upsert('PRIVATE_DOCUMENTS', $doc->id, [
            'document_kind' => $doc->kind,
            'owner_code' => $ownerCode,
            'vault_driver' => $doc->vault_driver,
            'provider_ref' => $ref,
            'original_filename' => mb_substr($originalFilename, 0, 120),
        ]);

        @unlink($path);
        $doc->forceFill(['staging_name' => null])->save();
    }

    /** Returns decrypted bytes. Authorisation MUST be checked by the caller (policy). */
    public function read(PrivateDocument $doc): string
    {
        if ($doc->staging_name) {
            $path = config('ffarena.uploads.staging_path').'/'.$doc->staging_name;
            $enc = is_file($path) ? file_get_contents($path) : throw new IntegrationException('Staged file missing', false);
        } else {
            $ref = AeadCipher::forPurpose('data')->decrypt($doc->vault_ref, 'docref|'.$doc->id);
            $enc = $this->vault->get($ref);
        }

        return AeadCipher::forPurpose('file')->decryptBinary($enc, 'doc|'.$doc->id);
    }

    public function deleteFromVault(string $documentId): void
    {
        $doc = PrivateDocument::find($documentId);
        if (! $doc) {
            return;
        }
        if ($doc->vault_ref) {
            $this->vault->delete(AeadCipher::forPurpose('data')->decrypt($doc->vault_ref, 'docref|'.$doc->id));
        }
        if ($doc->staging_name) {
            @unlink(config('ffarena.uploads.staging_path').'/'.$doc->staging_name);
        }
        app(\App\Services\Vault\PrivateDataStore::class)->delete('PRIVATE_DOCUMENTS', $doc->id);
        $doc->forceFill(['vault_ref' => null, 'staging_name' => null, 'sync_status' => 'DELETED'])->save();
    }
}
