<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SystemEventResource;
use App\Models\SystemEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SystemEventApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', SystemEvent::class);

        $query = SystemEvent::withoutVendorScope();

        if ($actor->isSuperAdmin()) {
            if ($request->filled('vendor_id')) {
                $query->where('vendor_id', (int) $request->query('vendor_id'));
            }
        } else {
            $query->where('vendor_id', $actor->resolvedVendorId());
        }

        if ($request->filled('event_type')) {
            $query->where('event_type', strtoupper((string) $request->query('event_type')));
        }
        if ($request->filled('category') && $request->query('category') !== 'all') {
            $query->where('category', strtolower((string) $request->query('category')));
        }
        if ($request->filled('priority') && $request->query('priority') !== 'all') {
            $query->where('priority', strtolower((string) $request->query('priority')));
        }
        if ($request->filled('processing_status') && $request->query('processing_status') !== 'all') {
            $query->where('processing_status', strtolower((string) $request->query('processing_status')));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $paginator = $query->latest('id')->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $paginator->getCollection()->map(fn (SystemEvent $e) => (new SystemEventResource($e))->resolve($request)),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'updated_at' => now()->toIso8601String(),
                'refresh_mode' => 'polling',
            ],
        ]);
    }
}
