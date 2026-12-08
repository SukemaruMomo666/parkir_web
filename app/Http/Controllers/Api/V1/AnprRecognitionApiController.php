<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Anpr\ReviewAnprRecognitionRequest;
use App\Http\Resources\AnprRecognitionResource;
use App\Http\Resources\GateCommandResource;
use App\Http\Resources\ParkingSessionResource;
use App\Models\AnprCapture;
use App\Models\AnprRecognition;
use App\Models\User;
use App\Services\Anpr\AnprProcessingService;
use App\Services\Anpr\PlateNormalizationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnprRecognitionApiController extends Controller
{
    public function __construct(
        protected AnprProcessingService $processingService,
        protected PlateNormalizationService $normalizer,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', AnprRecognition::class);

        $query = $this->scopedQueryForActor($user, $request);

        if ($request->filled('location_id')) {
            $query->where('location_id', (int) $request->integer('location_id'));
        }
        if ($request->filled('gate_id')) {
            $query->where('gate_id', (int) $request->integer('gate_id'));
        }
        if ($request->filled('processing_status')) {
            $query->where('processing_status', strtolower((string) $request->input('processing_status')));
        }
        if ($request->filled('review_status')) {
            $query->where('review_status', strtolower((string) $request->input('review_status')));
        }
        if ($request->filled('plate')) {
            $key = $this->normalizer->normalize((string) $request->input('plate'))['plate_key'];
            if ($key) {
                $query->where('plate_key', 'like', '%' . $key . '%');
            }
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', (string) $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', (string) $request->input('date_to'));
        }

        $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));
        $paginator = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => AnprRecognitionResource::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $rec = AnprRecognition::withoutVendorScope()->find($id);

        if (! $rec) {
            return response()->json(['status' => 'error', 'message' => 'ANPR recognition record not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $rec);

        $rec->load([
            'capture' => fn ($q) => $q->withoutVendorScope(),
            'location' => fn ($q) => $q->withoutVendorScope(),
            'gate' => fn ($q) => $q->withoutVendorScope(),
            'iotDevice' => fn ($q) => $q->withoutVendorScope(),
            'parkingSession' => fn ($q) => $q->withoutVendorScope(),
            'vehicle',
            'reviewedByUser',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => (new AnprRecognitionResource($rec))->resolve($request),
        ]);
    }

    public function image(Request $request, int $id): StreamedResponse|JsonResponse
    {
        $rec = AnprRecognition::withoutVendorScope()
            ->with(['vehicle', 'parkingSession' => fn ($q) => $q->withoutVendorScope()])
            ->find($id);

        if (! $rec) {
            return response()->json(['status' => 'error', 'message' => 'ANPR recognition record not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $rec);

        $capture = AnprCapture::withoutVendorScope()->find($rec->anpr_capture_id);
        if (! $capture) {
            return response()->json(['status' => 'error', 'message' => 'ANPR capture image not found.'], 404);
        }
        $disk = $capture->image_disk ?: 'local';
        if ($capture->deleted_file_at !== null || ! Storage::disk($disk)->exists($capture->image_path)) {
            return response()->json(['status' => 'error', 'message' => 'Captured image is no longer available (expired or purged).'], 404);
        }

        return Storage::disk($disk)->response($capture->image_path, basename($capture->image_path), [
            'Content-Type' => $capture->image_mime ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function review(ReviewAnprRecognitionRequest $request, int $id): JsonResponse
    {
        $rec = AnprRecognition::withoutVendorScope()->find($id);
        if (! $rec) {
            return response()->json(['status' => 'error', 'message' => 'ANPR recognition record not found.'], 404);
        }

        try {
            $result = $this->processingService->reviewRecognition($request->user(), $rec, $request->validated());
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'ANPR recognition reviewed and audit log recorded.',
            'data' => [
                'recognition' => (new AnprRecognitionResource($result['recognition']))->resolve($request),
                'session' => $result['session'] ? (new ParkingSessionResource($result['session']))->resolve($request) : null,
                'open_command' => $result['open_command'] ? (new GateCommandResource($result['open_command']))->resolve($request) : null,
            ],
        ]);
    }

    public function vehicleHistory(Request $request, string $plate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', AnprRecognition::class);

        $norm = $this->normalizer->normalize($plate);
        if (! $norm['plate_key']) {
            return response()->json(['status' => 'error', 'message' => 'Invalid vehicle plate parameter.'], 422);
        }

        if ($user->isDriver()) {
            $ownsPlate = $user->vehicles()->where('plate_normalized', $norm['plate_key'])->exists();
            if (! $ownsPlate) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden: Drivers may only view recognition history for their own registered vehicles.',
                ], 403);
            }
        }

        $query = $this->scopedQueryForActor($user, $request)
            ->where('plate_key', $norm['plate_key']);

        $records = $query->limit(50)->get();

        return response()->json([
            'status' => 'success',
            'meta' => [
                'plate_key' => $norm['plate_key'],
                'normalized_plate' => $norm['normalized_plate'],
                'count' => $records->count(),
            ],
            'data' => AnprRecognitionResource::collection($records)->resolve($request),
        ]);
    }

    protected function scopedQueryForActor(User $user, Request $request)
    {
        $query = AnprRecognition::withoutVendorScope()
            ->with([
                'capture' => fn ($q) => $q->withoutVendorScope(),
                'location' => fn ($q) => $q->withoutVendorScope(),
                'gate' => fn ($q) => $q->withoutVendorScope(),
                'iotDevice' => fn ($q) => $q->withoutVendorScope(),
                'parkingSession' => fn ($q) => $q->withoutVendorScope(),
                'vehicle',
                'reviewedByUser',
            ])
            ->latest('id');

        if ($user->isSuperAdmin() || $user->hasPermission('manage_platform_iot')) {
            if ($request->filled('vendor_id')) {
                $query->where('vendor_id', (int) $request->integer('vendor_id'));
            }

            return $query;
        }

        if ($user->isVendor()) {
            $vendorId = TenantContext::vendorId() ?? $user->resolvedVendorId();
            if ($vendorId !== null) {
                $query->where('vendor_id', $vendorId);
            } else {
                $vendorIds = $user->vendors()->pluck('vendors.id')->all();
                if ($vendorIds !== []) {
                    $query->whereIn('vendor_id', $vendorIds);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }

            return $query;
        }

        if ($user->isDriver()) {
            $ownedPlateKeys = $user->vehicles()->pluck('plate_normalized')->filter()->values()->all();

            return $query->where(function ($q) use ($user, $ownedPlateKeys) {
                $q->whereHas('vehicle', fn ($vq) => $vq->where('user_id', $user->id))
                    ->orWhereHas('parkingSession', fn ($sq) => $sq->where('user_id', $user->id));

                if ($ownedPlateKeys !== []) {
                    $q->orWhereIn('plate_key', $ownedPlateKeys);
                }
            });
        }

        return $query->whereRaw('1 = 0');
    }
}
