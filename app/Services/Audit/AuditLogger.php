<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * Sensitive key fragments that must never be persisted in audit logs.
     *
     * @var list<string>
     */
    private const REDACTED_KEY_FRAGMENTS = [
        'password',
        'token',
        'secret',
        'credential',
        'authorization',
        'api_key',
        'plaintext',
        'remember_token',
    ];

    public function record(
        string $action,
        ?Model $auditable = null,
        array $oldValues = [],
        array $newValues = [],
        ?User $actor = null,
        ?int $vendorId = null,
        array $metadata = []
    ): AuditLog {
        $request = request();
        $resolvedActor = $actor ?? $request?->user() ?? Auth::user();

        $rawAuditableVendor = ($auditable && ! ($auditable instanceof User))
            ? $auditable->getAttribute('vendor_id')
            : null;
        $auditableVendorId = (is_numeric($rawAuditableVendor) && (int) $rawAuditableVendor > 0)
            ? (int) $rawAuditableVendor
            : null;

        $resolvedVendorId = $vendorId
            ?? $auditableVendorId
            ?? $resolvedActor?->resolvedVendorId();

        $sanitizedNew = $this->sanitizePayload(array_merge($newValues, $metadata ? ['meta' => $metadata] : []));
        $sanitizedOld = $this->sanitizePayload($oldValues);

        return AuditLog::withoutVendorScope()->create([
            'vendor_id' => $resolvedVendorId,
            'actor_user_id' => $resolvedActor?->id,
            'actor_role' => $resolvedActor?->role ?? $resolvedActor?->account_type,
            'action' => $action,
            'auditable_type' => $auditable ? $auditable->getMorphClass() : null,
            'auditable_id' => $auditable?->getKey(),
            'old_values' => empty($sanitizedOld) ? null : $sanitizedOld,
            'new_values' => empty($sanitizedNew) ? null : $sanitizedNew,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'request_id' => $request?->header('X-Request-Id'),
            'created_at' => now(),
        ]);
    }

    public function sanitizePayload(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitizePayload($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::REDACTED_KEY_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
