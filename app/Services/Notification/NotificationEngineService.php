<?php

namespace App\Services\Notification;

use App\Enums\NotificationCategory;
use App\Enums\NotificationPriority;
use App\Models\Notification;
use App\Models\SystemEvent;
use App\Models\User;
use App\Support\Auth\RoleRegistry;
use Illuminate\Support\Facades\DB;

final class NotificationEngineService
{
    private const SENSITIVE_KEYS = [
        'secret',
        'token',
        'password',
        'signature',
        'api_key',
        'credential',
        'plaintext',
        'qr_token',
    ];

    public function __construct(
        protected NotificationPreferenceService $preferenceService,
    ) {}

    /**
     * Convert a recorded SystemEvent into deduplicated, preference-checked, role-scoped Notifications.
     */
    public function dispatchForEvent(SystemEvent $event): int
    {
        $payload = is_array($event->payload_json) ? $event->payload_json : [];
        $safePayload = $this->sanitizeMetadata($payload);
        $specs = $this->buildRecipientSpecs($event, $safePayload);

        if (empty($specs)) {
            return 0;
        }

        $cooldownSeconds = max(0, (int) config('notifications.dedupe_cooldown_seconds', 300));
        $now = now();
        $createdCount = 0;

        foreach ($specs as $spec) {
            /** @var User $recipient */
            $recipient = $spec['user'];
            $category = (string) $spec['category'];
            $priority = (string) $spec['priority'];
            $dedupeKey = $spec['dedupe_key'] ?? ($event->dedupe_key ? $event->dedupe_key . ':u' . $recipient->id : null);

            if (! $this->preferenceService->isChannelEnabled($recipient, $category, 'in_app')) {
                continue;
            }

            if ($dedupeKey !== null && $cooldownSeconds > 0) {
                $recentExists = Notification::withoutVendorScope()
                    ->where('user_id', $recipient->id)
                    ->where('dedupe_key', $dedupeKey)
                    ->where('created_at', '>=', $now->copy()->subSeconds($cooldownSeconds))
                    ->exists();

                if ($recentExists) {
                    continue;
                }
            }

            Notification::withoutVendorScope()->create([
                'user_id' => $recipient->id,
                'vendor_id' => $spec['vendor_id'],
                'location_id' => $event->location_id,
                'system_event_id' => $event->id,
                'portal_scope' => $spec['portal_scope'],
                'category' => NotificationCategory::tryFrom($category) ?? NotificationCategory::System,
                'priority' => NotificationPriority::tryFrom($priority) ?? NotificationPriority::Info,
                'title' => mb_substr((string) $spec['title'], 0, 150),
                'message' => (string) $spec['message'],
                'reference_type' => $event->related_type,
                'reference_id' => $event->related_id,
                'dedupe_key' => $dedupeKey ? mb_substr($dedupeKey, 0, 120) : null,
                'action_url' => $spec['action_url'],
                'is_read' => false,
                'delivery_channel' => 'in_app',
                'delivery_status' => 'delivered',
                'metadata_json' => array_merge($safePayload, [
                    'event_uuid' => $event->event_uuid,
                    'event_type' => $event->event_type,
                    'location_id' => $event->location_id,
                    'priority' => $priority,
                ]),
            ]);

            $createdCount++;
        }

        return $createdCount;
    }

    /**
     * Build notification specs tailored cleanly per portal (driver, vendor, admin) without cross-tenant or PII leaks.
     *
     * @return list<array<string, mixed>>
     */
    private function buildRecipientSpecs(SystemEvent $event, array $payload): array
    {
        $specs = [];
        $eventType = strtoupper(trim((string) $event->event_type));
        $category = $event->category?->value ?? 'system';
        $priority = $event->priority?->value ?? 'info';

        $driverId = isset($payload['driver_user_id']) && is_numeric($payload['driver_user_id'])
            ? (int) $payload['driver_user_id']
            : null;
        $plate = (string) ($payload['plate_number'] ?? '');
        $locName = (string) ($payload['location_name'] ?? 'Parking Location');
        $refCode = (string) ($payload['reference_code'] ?? ($event->related_id ?? ''));

        // 1. Driver Notifications (strictly private to driver_user_id)
        if ($driverId !== null) {
            $driver = User::where('status', 'Active')->find($driverId);
            if ($driver) {
                $driverTemplate = $this->driverTemplate($eventType, $locName, $plate, $refCode, $payload);
                if ($driverTemplate !== null) {
                    $specs[] = [
                        'user' => $driver,
                        'vendor_id' => $event->vendor_id,
                        'portal_scope' => 'driver',
                        'category' => $driverTemplate['category'] ?? $category,
                        'priority' => $driverTemplate['priority'] ?? $priority,
                        'title' => $driverTemplate['title'],
                        'message' => $driverTemplate['message'],
                        'action_url' => $driverTemplate['action_url'],
                        'dedupe_key' => $event->dedupe_key ? $event->dedupe_key . ':drv' . $driver->id : null,
                    ];
                }
            }
        }

        // 2. Vendor Staff Notifications (strictly scoped to event->vendor_id)
        if ($event->vendor_id !== null) {
            $vendorTemplate = $this->vendorTemplate($eventType, $locName, $plate, $refCode, $payload);
            if ($vendorTemplate !== null) {
                $vendorUsers = $this->resolveVendorRecipients((int) $event->vendor_id);
                foreach ($vendorUsers as $vUser) {
                    $specs[] = [
                        'user' => $vUser,
                        'vendor_id' => $event->vendor_id,
                        'portal_scope' => 'vendor',
                        'category' => $vendorTemplate['category'] ?? $category,
                        'priority' => $vendorTemplate['priority'] ?? $priority,
                        'title' => $vendorTemplate['title'],
                        'message' => $vendorTemplate['message'],
                        'action_url' => $vendorTemplate['action_url'],
                        'dedupe_key' => $event->dedupe_key ? $event->dedupe_key . ':vnd' . $vUser->id : null,
                    ];
                }
            }
        }

        // 3. Super Admin Notifications (no unnecessary driver PII)
        $adminTemplate = $this->adminTemplate($eventType, $locName, $refCode, $payload);
        if ($adminTemplate !== null) {
            $admins = $this->resolveSuperAdminRecipients();
            foreach ($admins as $admin) {
                $specs[] = [
                    'user' => $admin,
                    'vendor_id' => $event->vendor_id,
                    'portal_scope' => 'admin',
                    'category' => $adminTemplate['category'] ?? $category,
                    'priority' => $adminTemplate['priority'] ?? $priority,
                    'title' => $adminTemplate['title'],
                    'message' => $adminTemplate['message'],
                    'action_url' => $adminTemplate['action_url'],
                    'dedupe_key' => $event->dedupe_key ? $event->dedupe_key . ':adm' . $admin->id : null,
                ];
            }
        }

        return $specs;
    }

    private function driverTemplate(string $eventType, string $locName, string $plate, string $refCode, array $payload): ?array
    {
        return match ($eventType) {
            'VEHICLE_ENTERED' => [
                'category' => 'parking',
                'priority' => 'info',
                'title' => 'Vehicle Entered Parking',
                'message' => "Vehicle {$plate} entered {$locName}. Ticket is active ({$refCode}).",
                'action_url' => '/active-parking',
            ],
            'TICKET_ISSUED' => [
                'category' => 'parking',
                'priority' => 'info',
                'title' => 'Parking Ticket Issued',
                'message' => "Digital ticket {$refCode} generated for {$locName}.",
                'action_url' => '/active-parking',
            ],
            'PAYMENT_COMPLETED' => [
                'category' => 'payment',
                'priority' => 'success',
                'title' => 'Payment Verified',
                'message' => 'Payment Rp ' . number_format((int) ($payload['amount'] ?? 0), 0, ',', '.') . " confirmed ({$refCode}).",
                'action_url' => ! empty($payload['reservation_code']) ? '/reservations' : '/history',
            ],
            'PAYMENT_FAILED' => [
                'category' => 'payment',
                'priority' => 'warning',
                'title' => 'Payment Attempt Failed',
                'message' => "Payment failed for {$refCode}: " . ($payload['reason'] ?? 'Please retry with another method.'),
                'action_url' => ! empty($payload['reservation_code']) ? "/payment?type=reservation&ref={$payload['reservation_code']}" : '/payment',
            ],
            'EXIT_AUTHORIZED' => [
                'category' => 'parking',
                'priority' => 'success',
                'title' => 'Exit Authorized',
                'message' => "Vehicle {$plate} is cleared to exit {$locName}.",
                'action_url' => '/active-parking',
            ],
            'VEHICLE_EXITED' => [
                'category' => 'parking',
                'priority' => 'success',
                'title' => 'Parking Session Completed',
                'message' => "Vehicle {$plate} exited {$locName}. Receipt recorded under {$refCode}.",
                'action_url' => '/history',
            ],
            'RESERVATION_CREATED' => [
                'category' => 'reservation',
                'priority' => 'info',
                'title' => 'Reservation Created',
                'message' => "Reservation {$refCode} created at {$locName}. Please complete payment before expiry.",
                'action_url' => '/reservations',
            ],
            'RESERVATION_CONFIRMED' => [
                'category' => 'reservation',
                'priority' => 'success',
                'title' => 'Reservation Confirmed',
                'message' => "Reservation {$refCode} at {$locName} is confirmed. Check-in QR is ready.",
                'action_url' => '/reservations',
            ],
            'RESERVATION_REMINDER' => [
                'category' => 'reservation',
                'priority' => 'info',
                'title' => 'Reservation Starting Soon',
                'message' => "Reminder: reservation {$refCode} at {$locName} starts soon.",
                'action_url' => '/reservations',
            ],
            'RESERVATION_CANCELLED' => [
                'category' => 'reservation',
                'priority' => 'warning',
                'title' => 'Reservation Cancelled',
                'message' => "Reservation {$refCode} at {$locName} was cancelled.",
                'action_url' => '/reservations',
            ],
            'RESERVATION_EXPIRED' => [
                'category' => 'reservation',
                'priority' => 'warning',
                'title' => 'Reservation Expired',
                'message' => "Unpaid reservation {$refCode} at {$locName} expired and slot was released.",
                'action_url' => '/reservations',
            ],
            default => null,
        };
    }

    private function vendorTemplate(string $eventType, string $locName, string $plate, string $refCode, array $payload): ?array
    {
        return match ($eventType) {
            'VEHICLE_ENTERED' => [
                'category' => 'parking',
                'priority' => 'info',
                'title' => "Vehicle Entry: {$plate}",
                'message' => "Session {$refCode} started at {$locName}.",
                'action_url' => '/vendor/parking-sessions',
            ],
            'VEHICLE_EXITED' => [
                'category' => 'parking',
                'priority' => 'info',
                'title' => "Vehicle Exited: {$plate}",
                'message' => "Session {$refCode} completed at {$locName}.",
                'action_url' => '/vendor/parking-sessions',
            ],
            'RESERVATION_CREATED' => [
                'category' => 'reservation',
                'priority' => 'info',
                'title' => "New Reservation {$refCode}",
                'message' => "Vehicle {$plate} reserved parking at {$locName}.",
                'action_url' => '/vendor/reservations',
            ],
            'RESERVATION_CANCELLED' => [
                'category' => 'reservation',
                'priority' => 'warning',
                'title' => "Reservation Cancelled {$refCode}",
                'message' => "Reservation {$refCode} at {$locName} was cancelled.",
                'action_url' => '/vendor/reservations',
            ],
            'PAYMENT_COMPLETED' => [
                'category' => 'payment',
                'priority' => 'success',
                'title' => "Payment Received ({$refCode})",
                'message' => 'Verified settlement Rp ' . number_format((int) ($payload['amount'] ?? 0), 0, ',', '.') . " at {$locName}.",
                'action_url' => '/vendor/transactions',
            ],
            'PAYMENT_FAILED' => [
                'category' => 'payment',
                'priority' => 'warning',
                'title' => "Transaction Failed ({$refCode})",
                'message' => 'Payment failed at ' . $locName . ': ' . ($payload['reason'] ?? 'Gateway declined.'),
                'action_url' => '/vendor/transactions',
            ],
            'GATE_ERROR' => [
                'category' => 'gate',
                'priority' => 'critical',
                'title' => 'Gate Barrier Fault',
                'message' => ($payload['message'] ?? "Barrier gate failed executing command at {$locName}."),
                'action_url' => '/vendor/gates',
            ],
            'DEVICE_OFFLINE' => [
                'category' => 'iot',
                'priority' => 'warning',
                'title' => 'IoT Device Offline',
                'message' => ($payload['device_code'] ?? 'ESP32') . " at {$locName} missed heartbeat timeout.",
                'action_url' => '/vendor/iot-devices',
            ],
            'DEVICE_ONLINE' => [
                'category' => 'iot',
                'priority' => 'success',
                'title' => 'IoT Device Back Online',
                'message' => ($payload['device_code'] ?? 'ESP32') . " at {$locName} resumed heartbeat.",
                'action_url' => '/vendor/iot-devices',
            ],
            'ANPR_FAILED' => [
                'category' => 'vehicle',
                'priority' => 'warning',
                'title' => 'ANPR Recognition Error',
                'message' => ($payload['message'] ?? "Camera OCR failure at {$locName}; manual verification needed."),
                'action_url' => '/vendor/anpr',
            ],
            'DEVICE_MAINTENANCE' => [
                'category' => 'maintenance',
                'priority' => 'info',
                'title' => 'Device Entered Maintenance',
                'message' => ($payload['device_code'] ?? 'Device') . " placed in maintenance mode at {$locName}.",
                'action_url' => '/vendor/iot-devices',
            ],
            default => null,
        };
    }

    private function adminTemplate(string $eventType, string $locName, string $refCode, array $payload): ?array
    {
        return match ($eventType) {
            'VENDOR_CREATED' => [
                'category' => 'system',
                'priority' => 'info',
                'title' => 'New Vendor Tenant Registered',
                'message' => 'Vendor ' . ($payload['vendor_name'] ?? $refCode) . ' registered on platform.',
                'action_url' => '/admin/tenants',
            ],
            'DEVICE_OFFLINE' => [
                'category' => 'iot',
                'priority' => 'warning',
                'title' => 'Fleet Device Offline Alert',
                'message' => 'Device ' . ($payload['device_code'] ?? $refCode) . " offline at {$locName}.",
                'action_url' => '/admin/iot',
            ],
            'SECURITY_ALERT', 'AUTH_FAILURE_SPIKE' => [
                'category' => 'security',
                'priority' => 'critical',
                'title' => 'Platform Security Alert',
                'message' => (string) ($payload['message'] ?? 'Multiple authentication or security anomalies detected.'),
                'action_url' => '/admin/alerts',
            ],
            'INTEGRATION_FAILED', 'SYSTEM_ALERT', 'GATE_ERROR' => [
                'category' => 'system',
                'priority' => 'critical',
                'title' => "Platform Operational Alert ({$eventType})",
                'message' => (string) ($payload['message'] ?? "Critical operational event recorded at {$locName}."),
                'action_url' => '/admin/alerts',
            ],
            default => null,
        };
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function resolveVendorRecipients(int $vendorId)
    {
        $linkedIds = DB::table('vendor_user')
            ->where('vendor_id', $vendorId)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $directIds = User::where('vendor_id', $vendorId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allIds = array_values(array_unique(array_merge($linkedIds, $directIds)));
        if (empty($allIds)) {
            return collect();
        }

        return User::whereIn('id', $allIds)
            ->where('status', 'Active')
            ->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function resolveSuperAdminRecipients()
    {
        return User::where('status', 'Active')
            ->get()
            ->filter(fn (User $u) => in_array(
                RoleRegistry::normalizeRoleSlug($u->role, $u->account_type),
                [RoleRegistry::ROLE_SUPER_ADMIN, RoleRegistry::ROLE_ADMIN_SUPPORT, RoleRegistry::ROLE_TECHNICAL_ADMIN],
                true
            ) || $u->isSuperAdmin())
            ->values();
    }

    public function markAsRead(Notification $notification): Notification
    {
        if (! $notification->is_read) {
            $notification->forceFill([
                'is_read' => true,
                'read_at' => now(),
            ])->save();
        }

        return $notification->fresh();
    }

    public function unreadCountFor(User $actor, ?string $portalScope = null): int
    {
        $query = Notification::withoutVendorScope()
            ->whereNull('archived_at')
            ->where('is_read', false);

        if ($portalScope !== null) {
            $query->where('portal_scope', $portalScope);
        }

        if ($actor->isSuperAdmin()) {
            return $query->where(function ($q) use ($actor) {
                $q->where('user_id', $actor->id)
                    ->orWhere('portal_scope', 'admin');
            })->count();
        }

        if ($actor->isVendor()) {
            $vendorId = $actor->resolvedVendorId();

            return $query->where('portal_scope', $portalScope ?? 'vendor')
                ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
                ->where(function ($q) use ($actor) {
                    $q->where('user_id', $actor->id)->orWhereNull('user_id');
                })
                ->count();
        }

        return $query->where('user_id', $actor->id)
            ->where('portal_scope', $portalScope ?? 'driver')
            ->count();
    }

    public function sanitizeMetadata(array $payload): array
    {
        $clean = [];
        foreach ($payload as $k => $v) {
            $lk = strtolower((string) $k);
            $sensitive = false;
            foreach (self::SENSITIVE_KEYS as $frag) {
                if (str_contains($lk, $frag)) {
                    $sensitive = true;
                    break;
                }
            }
            if ($sensitive) {
                $clean[$k] = '[REDACTED]';
                continue;
            }
            $clean[$k] = is_array($v) ? $this->sanitizeMetadata($v) : $v;
        }

        return $clean;
    }
}
