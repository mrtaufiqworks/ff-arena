<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SecurityEvent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Append-oriented audit trail (spec §29). Callers must pass only non-sensitive
 * state: never raw MyKad numbers, names, contact details, tokens or file contents.
 */
class AuditLogger
{
    private const FORBIDDEN_KEYS = ['mykad', 'ic', 'password', 'token', 'email', 'phone', 'full_name', 'name_raw', 'spm_candidate_no', 'secret', 'credential'];

    public function log(string $action, ?string $entityType = null, ?string $entityId = null, ?array $before = null, ?array $after = null, ?string $reason = null): void
    {
        $user = Auth::user();
        AuditLog::create([
            'user_id' => $user?->id,
            'user_role' => $user?->primaryRole()?->value,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before' => $this->scrub($before),
            'after' => $this->scrub($after),
            'reason' => $reason ? Str::limit($reason, 480) : null,
            'correlation_id' => request()?->attributes->get('correlation_id'),
            'ip_address' => request()?->ip(),
        ]);
    }

    public function security(string $type, ?string $userId = null, array $context = []): void
    {
        SecurityEvent::create([
            'type' => $type,
            'user_id' => $userId,
            'ip_address' => request()?->ip(),
            'context' => $this->scrub($context),
        ]);
    }

    private function scrub(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->scrub($v);
            } elseif (is_string($k) && in_array(strtolower($k), self::FORBIDDEN_KEYS, true)) {
                $data[$k] = '[REDACTED]';
            } elseif ($v instanceof \BackedEnum) {
                $data[$k] = $v->value;
            }
        }

        return $data;
    }
}
