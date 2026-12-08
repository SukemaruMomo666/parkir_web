<?php

namespace App\Services\Anpr;

use App\Enums\AnprProcessingStatus;
use App\Exceptions\DomainConflictException;
use App\Models\AnprCapture;
use App\Models\IoTDevice;
use App\Models\ParkingGate;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AnprImageCaptureService
{
    /**
     * Store a captured vehicle image safely on private disk and prevent duplicates.
     *
     * @return array{capture: AnprCapture, duplicate: bool}
     */
    public function storeCapture(IoTDevice $device, UploadedFile $file, array $meta = []): array
    {
        $gate = $this->resolveAuthorizedGate($device, isset($meta['gate_id']) ? (int) $meta['gate_id'] : null);

        $idempotencyKey = isset($meta['idempotency_key']) && trim((string) $meta['idempotency_key']) !== ''
            ? trim((string) $meta['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = AnprCapture::withoutVendorScope()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->iot_device_id !== (int) $device->id) {
                    throw new DomainConflictException(
                        'Capture idempotency key belongs to another device.',
                        'IDEMPOTENCY_KEY_CONFLICT'
                    );
                }

                return ['capture' => $existing, 'duplicate' => true];
            }
        }

        $sha256 = hash_file('sha256', (string) $file->getRealPath());
        $windowSec = max(0, (int) config('anpr.duplicate_window_seconds', 60));

        if ($windowSec > 0) {
            $recentDuplicate = AnprCapture::withoutVendorScope()
                ->where('iot_device_id', $device->id)
                ->where('image_sha256', $sha256)
                ->where('received_at', '>=', now()->subSeconds($windowSec))
                ->latest('id')
                ->first();

            if ($recentDuplicate) {
                return ['capture' => $recentDuplicate, 'duplicate' => true];
            }
        }

        $disk = (string) config('anpr.storage_disk', 'local');
        if ($disk === 'public') {
            $disk = 'local'; // Never store raw ANPR captures on unauthenticated public storage
        }

        $captureUuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $directory = sprintf('anpr/%d/%d/%s', $device->vendor_id, $device->location_id, now()->format('Y-m-d'));
        $filename = "{$captureUuid}.{$ext}";
        $storedPath = $file->storeAs($directory, $filename, ['disk' => $disk]);

        $now = now();
        $retentionDays = max(1, (int) config('anpr.retention_days', 30));
        $capturedAt = ! empty($meta['captured_at']) ? Carbon::parse($meta['captured_at']) : $now;

        $capture = AnprCapture::withoutVendorScope()->create([
            'capture_uuid' => $captureUuid,
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'gate_id' => $gate?->id,
            'iot_device_id' => $device->id,
            'idempotency_key' => $idempotencyKey,
            'image_disk' => $disk,
            'image_path' => $storedPath,
            'image_mime' => $file->getMimeType() ?: 'image/jpeg',
            'image_size_bytes' => (int) ($file->getSize() ?: 0),
            'image_sha256' => $sha256,
            'captured_at' => $capturedAt,
            'received_at' => $now,
            'processing_status' => AnprProcessingStatus::Pending,
            'expires_at' => $now->copy()->addDays($retentionDays),
            'metadata_json' => array_filter([
                'camera_firmware' => $device->firmware_version,
                'original_extension' => $ext,
                'sensor_trigger' => $meta['sensor_trigger'] ?? null,
            ], fn ($v) => $v !== null),
        ]);

        return ['capture' => $capture, 'duplicate' => false];
    }

    /**
     * Delete expired capture files per storage retention policy.
     */
    public function pruneExpiredCaptures(): int
    {
        $expired = AnprCapture::withoutVendorScope()
            ->whereNull('deleted_file_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        $purged = 0;
        foreach ($expired as $capture) {
            if ($capture->image_path && Storage::disk($capture->image_disk ?: 'local')->exists($capture->image_path)) {
                Storage::disk($capture->image_disk ?: 'local')->delete($capture->image_path);
            }

            $capture->update(['deleted_file_at' => now()]);
            $purged++;
        }

        return $purged;
    }

    protected function resolveAuthorizedGate(IoTDevice $device, ?int $requestedGateId): ?ParkingGate
    {
        $gateId = $requestedGateId ?: $device->gate_id;
        if (! $gateId) {
            return null;
        }

        $gate = ParkingGate::withoutVendorScope()->find($gateId);
        if (! $gate) {
            throw ValidationException::withMessages(['gate_id' => ['Referenced parking gate not found.']]);
        }

        if ((int) $gate->vendor_id !== (int) $device->vendor_id || (int) $gate->location_id !== (int) $device->location_id) {
            throw new AuthorizationException('Forbidden: Device cannot upload captures for another vendor or location gate.');
        }

        if ($device->gate_id !== null && (int) $device->gate_id !== (int) $gate->id) {
            throw new AuthorizationException('Forbidden: Device is strictly assigned to a different gate ID.');
        }

        return $gate;
    }
}
