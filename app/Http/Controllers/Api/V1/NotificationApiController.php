<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Services\Notification\NotificationPreferenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NotificationApiController extends Controller
{
    public function __construct(
        protected NotificationPreferenceService $preferenceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Notification::class);

        $query = Notification::withoutVendorScope()
            ->where(function ($q) use ($actor) {
                if ($actor->isSuperAdmin()) {
                    $q->where('user_id', $actor->id)
                        ->orWhere('portal_scope', 'admin');
                } elseif ($actor->isVendor()) {
                    $q->where('user_id', $actor->id)
                        ->where('portal_scope', 'vendor')
                        ->where('vendor_id', $actor->resolvedVendorId());
                } else {
                    $q->where('user_id', $actor->id)
                        ->where('portal_scope', 'driver');
                }
            })
            ->whereNull('archived_at');

        if ($request->filled('category') && $request->query('category') !== 'all') {
            $query->where('category', strtolower((string) $request->query('category')));
        }
        if ($request->filled('priority') && $request->query('priority') !== 'all') {
            $query->where('priority', strtolower((string) $request->query('priority')));
        }
        if ($request->has('is_read') && $request->query('is_read') !== 'all') {
            $query->where('is_read', filter_var($request->query('is_read'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('date_to'));
        }
        if ($request->filled('q')) {
            $q = trim((string) $request->query('q'));
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")->orWhere('message', 'like', "%{$q}%");
            });
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $query->latest('id')->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $paginator->getCollection()->map(fn (Notification $n) => (new NotificationResource($n))->resolve($request)),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'refresh_mode' => 'polling',
                'polling_interval_seconds' => (int) config('notifications.polling_interval_seconds', 15),
                'updated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Notification::class);

        $count = Notification::withoutVendorScope()
            ->whereNull('archived_at')
            ->where('is_read', false)
            ->where(function ($q) use ($actor) {
                if ($actor->isSuperAdmin()) {
                    $q->where('user_id', $actor->id)->orWhere('portal_scope', 'admin');
                } elseif ($actor->isVendor()) {
                    $q->where('user_id', $actor->id)
                        ->where('portal_scope', 'vendor')
                        ->where('vendor_id', $actor->resolvedVendorId());
                } else {
                    $q->where('user_id', $actor->id)->where('portal_scope', 'driver');
                }
            })
            ->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'unread_count' => $count,
                'refresh_mode' => 'polling',
                'updated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $notification = Notification::withoutVendorScope()->find($id);
        if (! $notification) {
            return response()->json(['status' => 'error', 'message' => 'Notification not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $notification);

        if (! $notification->is_read) {
            $notification->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Notification marked as read.',
            'data' => (new NotificationResource($notification->fresh()))->resolve($request),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Notification::class);

        $updated = Notification::withoutVendorScope()
            ->where('is_read', false)
            ->where(function ($q) use ($actor) {
                if ($actor->isSuperAdmin()) {
                    $q->where('user_id', $actor->id)->orWhere('portal_scope', 'admin');
                } elseif ($actor->isVendor()) {
                    $q->where('user_id', $actor->id)
                        ->where('portal_scope', 'vendor')
                        ->where('vendor_id', $actor->resolvedVendorId());
                } else {
                    $q->where('user_id', $actor->id)->where('portal_scope', 'driver');
                }
            })
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return response()->json([
            'status' => 'success',
            'message' => 'All notifications marked as read.',
            'data' => [
                'updated_count' => $updated,
                'unread_count' => 0,
            ],
        ]);
    }

    public function preferences(Request $request): JsonResponse
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Notification::class);

        return response()->json([
            'status' => 'success',
            'data' => $this->preferenceService->getForUser($actor),
        ]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Notification::class);

        $validated = $request->validate([
            'preferences' => ['required', 'array', 'min:1'],
            'preferences.*.category' => ['required', 'string', 'max:32'],
            'preferences.*.in_app_enabled' => ['nullable', 'boolean'],
            'preferences.*.email_enabled' => ['nullable', 'boolean'],
            'preferences.*.push_enabled' => ['nullable', 'boolean'],
        ]);

        $updated = $this->preferenceService->updateForUser($actor, $validated['preferences']);

        return response()->json([
            'status' => 'success',
            'message' => 'Notification preferences saved cleanly.',
            'data' => $updated,
        ]);
    }
}
