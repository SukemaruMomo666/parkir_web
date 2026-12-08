<?php

namespace App\Services\Notification;

use App\Enums\NotificationCategory;
use App\Enums\NotificationPriority;
use App\Enums\SystemEventStatus;
use App\Jobs\ProcessSystemEventJob;
use App\Models\DeviceLog;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\SystemEvent;
use Illuminate\Support\Str;

final class EventCenterService
{
    public function __construct(
        protected NotificationEngineService $engine,
    ) {}

    /**
     * Record a validated SystemEvent and dispatch notifications (sync or queued per config).
     * Never loses the SystemEvent even if notification dispatch throws or queues fail.
     */
    public function recordAndDispatch(string $eventType, string $source, array $context = []): SystemEvent
    {
        $normalizedType = strtoupper(trim($eventType));
        $category = strtolower(trim((string) ($context['category'] ?? $this->inferCategory($normalizedType))));
        $priority = strtolower(trim((string) ($context['priority'] ?? $this->inferPriority($normalizedType))));
        $dedupeKey = isset($context['dedupe_key']) && trim((string) $context['dedupe_key']) !== ''
            ? trim((string) $context['dedupe_key'])
            : null;

        $cooldown = max(0, (int) config('notifications.dedupe_cooldown_seconds', 300));
        if ($dedupeKey !== null && $cooldown > 0) {
            $recentEvent = SystemEvent::withoutVendorScope()
                ->where('dedupe_key', $dedupeKey)
                ->where('occurred_at', '>=', now()->subSeconds($cooldown))
                ->latest('id')
                ->first();

            if ($recentEvent) {
                return $recentEvent;
            }
        }

        $safePayload = $this->engine->sanitizeMetadata((array) ($context['payload'] ?? []));

        $event = SystemEvent::withoutVendorScope()->create([
            'event_uuid' => (string) Str::uuid(),
            'event_type' => $normalizedType,
            'source' => trim($source),
            'category' => NotificationCategory::tryFrom($category) ?? NotificationCategory::System,
            'priority' => NotificationPriority::tryFrom($priority) ?? NotificationPriority::Info,
            'vendor_id' => $context['vendor_id'] ?? null,
            'location_id' => $context['location_id'] ?? null,
            'iot_device_id' => $context['iot_device_id'] ?? null,
            'related_type' => $context['related_type'] ?? null,
            'related_id' => isset($context['related_id']) ? (string) $context['related_id'] : null,
            'dedupe_key' => $dedupeKey ? mb_substr($dedupeKey, 0, 120) : null,
            'payload_json' => $safePayload,
            'processing_status' => SystemEventStatus::Pending,
            'attempts' => 0,
            'occurred_at' => $context['occurred_at'] ?? now(),
        ]);

        $mode = strtolower((string) ($context['dispatch_mode'] ?? config('notifications.dispatch_mode', 'sync')));
        if ($mode === 'queue') {
            ProcessSystemEventJob::dispatch($event->id)
                ->onQueue((string) config('notifications.queue_name', 'notifications'));
        } else {
            ProcessSystemEventJob::dispatchSync($event->id);
        }

        return $event->fresh();
    }

    public function retryFailedEvent(SystemEvent $event): SystemEvent
    {
        ProcessSystemEventJob::dispatchSync($event->id);

        return $event->fresh();
    }

    /**
     * Scan IoT devices past heartbeat timeout and emit deduplicated DEVICE_OFFLINE events.
     */
    public function detectOfflineDevicesAndEmit(?int $vendorId = null): int
    {
        $now = now();
        $devices = IoTDevice::withoutVendorScope()
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->whereIn('operational_status', ['active', 'maintenance'])
            ->get();

        $emitted = 0;
        foreach ($devices as $device) {
            if ($device->computedConnectionStatus($now)->value !== 'offline') {
                continue;
            }

            if ($device->connection_status?->value !== 'offline') {
                $device->forceFill(['connection_status' => 'offline'])->save();
            }

            $locName = $device->location_id
                ? (Location::withoutVendorScope()->whereKey($device->location_id)->value('name') ?? 'Location')
                : 'Location';

            $recent = SystemEvent::withoutVendorScope()
                ->where('dedupe_key', 'device-offline:' . $device->id)
                ->where('occurred_at', '>=', $now->copy()->subSeconds(max(1, (int) config('notifications.dedupe_cooldown_seconds', 300))))
                ->exists();

            if ($recent) {
                continue;
            }

            $this->recordAndDispatch('DEVICE_OFFLINE', 'iot_monitor', [
                'category' => 'iot',
                'priority' => 'warning',
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'related_type' => IoTDevice::class,
                'related_id' => (string) $device->id,
                'dedupe_key' => 'device-offline:' . $device->id,
                'payload' => [
                    'device_code' => $device->device_code,
                    'location_name' => $locName,
                    'last_heartbeat_at' => $device->last_heartbeat_at?->toIso8601String(),
                ],
            ]);

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $device->gate_id,
                'log_level' => 'warning',
                'event_type' => 'device_offline_detected',
                'message' => "Device [{$device->device_code}] detected offline past heartbeat timeout.",
                'logged_at' => $now,
            ]);

            $emitted++;
        }

        return $emitted;
    }

    private function inferCategory(string $eventType): string
    {
        return match (true) {
            str_starts_with($eventType, 'PAYMENT_') => 'payment',
            str_starts_with($eventType, 'RESERVATION_') => 'reservation',
            str_starts_with($eventType, 'GATE_') => 'gate',
            str_starts_with($eventType, 'DEVICE_') => 'iot',
            str_starts_with($eventType, 'ANPR_') => 'vehicle',
            str_contains($eventType, 'SECURITY'), str_contains($eventType, 'AUTH_') => 'security',
            str_contains($eventType, 'MAINTENANCE') => 'maintenance',
            str_starts_with($eventType, 'VEHICLE_'), str_starts_with($eventType, 'TICKET_'), str_starts_with($eventType, 'EXIT_') => 'parking',
            default => 'system',
        };
    }

    private function inferPriority(string $eventType): string
    {
        return match ($eventType) {
            'GATE_ERROR', 'SECURITY_ALERT', 'AUTH_FAILURE_SPIKE', 'INTEGRATION_FAILED', 'SYSTEM_ALERT' => 'critical',
            'PAYMENT_FAILED', 'DEVICE_OFFLINE', 'ANPR_FAILED', 'RESERVATION_CANCELLED', 'RESERVATION_EXPIRED' => 'warning',
            'PAYMENT_COMPLETED', 'RESERVATION_CONFIRMED', 'EXIT_AUTHORIZED', 'VEHICLE_EXITED', 'DEVICE_ONLINE' => 'success',
            default => 'info',
        };
    }
}
