<?php

namespace App\Http\Controllers;

use App\Enums\NotificationCategory;
use App\Models\Notification;
use App\Services\Notification\NotificationEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public const DRIVER_CATEGORIES = [
        'all' => 'All Updates',
        'session' => 'Parking Sessions',
        'reservation' => 'Reservations',
        'payment' => 'Payments & Receipts',
        'iot' => 'IoT & Gate Alerts',
        'system' => 'System Updates',
    ];

    public function __construct(
        protected NotificationEngineService $notificationEngine
    ) {
    }

    /**
     * Display Driver Notifications inbox (Page 18).
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'category' => (string) $request->query('category', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'priority' => (string) $request->query('priority', 'all'),
            'date' => trim((string) $request->query('date', '')),
        ];

        $baseQuery = Notification::forDriver($user)
            ->with('location')
            ->whereNull('archived_at');

        $allItems = (clone $baseQuery)->latest()->get();

        $query = clone $baseQuery;

        if ($filters['q'] !== '') {
            $search = strtolower($filters['q']);
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(message) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(COALESCE(reference_id, "")) LIKE ?', ["%{$search}%"]);
            });
        }

        if ($filters['status'] === 'unread') {
            $query->where('is_read', false);
        } elseif ($filters['status'] === 'read') {
            $query->where('is_read', true);
        }

        if ($filters['category'] !== 'all' && array_key_exists($filters['category'], self::DRIVER_CATEGORIES)) {
            $dbCategories = match ($filters['category']) {
                'session' => [NotificationCategory::Parking->value],
                'iot' => [NotificationCategory::Iot->value, NotificationCategory::Gate->value, NotificationCategory::Vehicle->value],
                default => [$filters['category']],
            };
            $query->whereIn('category', $dbCategories);
        }

        if (in_array($filters['priority'], ['critical', 'warning', 'info'], true)) {
            $query->where('priority', $filters['priority']);
        }

        if ($filters['date'] !== '') {
            $query->whereDate('created_at', $filters['date']);
        }

        $notifications = $query->latest()->limit(100)->get()->map(function (Notification $n): array {
            $meta = is_array($n->metadata_json) ? $n->metadata_json : [];
            $rawCat = $n->category?->value ?? (string) $n->category;

            $uiCategory = match ($rawCat) {
                'parking' => 'session',
                'gate', 'anpr' => 'iot',
                default => $rawCat,
            };

            return [
                'id' => (string) $n->id,
                'is_read' => (bool) $n->is_read,
                'category' => $uiCategory,
                'raw_category' => $rawCat,
                'priority' => $n->priority?->value ?? 'info',
                'title' => $n->title,
                'message' => $n->message,
                'facility' => $meta['location_name'] ?? $n->location?->name ?? null,
                'vehicle_plate' => $meta['plate_number'] ?? $meta['vehicle_plate'] ?? null,
                'reference' => $meta['event_reference'] ?? $n->reference_id ?? null,
                'created_at_formatted' => $n->created_at?->format('d M Y, H:i') ?? '',
                'relative_time' => $n->created_at?->diffForHumans() ?? 'just now',
                'action_url' => $n->action_url,
                'action_label' => $meta['action_label'] ?? 'View Details',
            ];
        })->all();

        $unread = $allItems->where('is_read', false)->count();
        $sessionCount = $allItems->filter(fn (Notification $n) => ($n->category?->value ?? $n->category) === 'parking')->count();
        $bookingReceiptCount = $allItems->filter(fn (Notification $n) => in_array($n->category?->value ?? $n->category, ['reservation', 'payment'], true))->count();

        $metrics = [
            'total' => $allItems->count(),
            'unread' => $unread,
            'read' => max(0, $allItems->count() - $unread),
            'sessions' => $sessionCount,
            'bookings_receipts' => $bookingReceiptCount,
            'by_category' => [
                'session' => $sessionCount,
                'reservation' => $allItems->filter(fn (Notification $n) => ($n->category?->value ?? $n->category) === 'reservation')->count(),
                'payment' => $allItems->filter(fn (Notification $n) => ($n->category?->value ?? $n->category) === 'payment')->count(),
            ],
        ];

        $hasActiveFilters = $filters['q'] !== ''
            || $filters['category'] !== 'all'
            || $filters['status'] !== 'all'
            || $filters['priority'] !== 'all'
            || $filters['date'] !== '';

        return view('notifications', [
            'notifications' => $notifications,
            'metrics' => $metrics,
            'filters' => $filters,
            'categories' => self::DRIVER_CATEGORIES,
            'hasActiveFilters' => $hasActiveFilters,
        ]);
    }

    /**
     * Mark a single notification as read.
     */
    public function markAsRead(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $notification = is_numeric($id) ? Notification::withoutVendorScope()->find((int) $id) : null;

        if (! $notification) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Notification not found.'], 404);
            }

            return redirect()->back()->with('notification_error', 'Notification not found.');
        }

        Gate::forUser($user)->authorize('update', $notification);

        $this->notificationEngine->markAsRead($notification);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'unread' => $this->notificationEngine->unreadCountFor($user),
            ]);
        }

        return redirect()->back()->with('notification_success', 'Notification marked as read.');
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllAsRead(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $count = Notification::forDriver($user)
            ->whereNull('archived_at')
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'updated_count' => $count,
                'unread' => 0,
            ]);
        }

        return redirect()->back()->with('notification_success', 'All notifications marked as read.');
    }

    /**
     * Archive / dismiss a notification.
     */
    public function destroy(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $notification = is_numeric($id) ? Notification::withoutVendorScope()->find((int) $id) : null;

        if (! $notification) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Notification not found.'], 404);
            }

            return redirect()->back()->with('notification_error', 'Notification not found.');
        }

        Gate::forUser($user)->authorize('update', $notification);

        $notification->update(['archived_at' => now()]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'unread' => $this->notificationEngine->unreadCountFor($user),
            ]);
        }

        return redirect()->back()->with('notification_success', 'Notification removed.');
    }

    /**
     * Return authoritative unread count (for navbar badge & polling sync).
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread' => Notification::forDriver($user)
                ->whereNull('archived_at')
                ->where('is_read', false)
                ->count(),
            'refresh_mode' => 'polling',
            'poll_interval_seconds' => 15,
        ]);
    }
}
