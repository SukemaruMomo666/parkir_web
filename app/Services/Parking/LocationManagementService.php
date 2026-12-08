<?php

namespace App\Services\Parking;

use App\Models\Location;
use App\Models\ParkingSession;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LocationManagementService
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected ParkingAvailabilityService $availabilityService,
    ) {}

    public function paginateForActor(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ParkingDomainHelper::scopeQueryForActor(Location::query(), $actor, $actor->isDriver())
            ->with(['vendor'])
            ->withCount(['parkingAreas', 'parkingGates', 'iotDevices']);

        if (! empty($filters['vendor_id']) && $filters['vendor_id'] !== 'all' && ParkingDomainHelper::canManageAllLocations($actor)) {
            $query->where('vendor_id', (int) $filters['vendor_id']);
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%")
                    ->orWhere('address', 'like', "%{$q}%")
                    ->orWhere('city', 'like', "%{$q}%")
                    ->orWhere('province', 'like', "%{$q}%");
            });
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', ParkingDomainHelper::normalizeLocationStatus((string) $filters['status']));
        }

        if (! empty($filters['city']) && $filters['city'] !== 'all') {
            $query->where('city', $filters['city']);
        }

        if (! empty($filters['province']) && $filters['province'] !== 'all') {
            $query->where('province', $filters['province']);
        }

        if (! empty($filters['facility_type']) && $filters['facility_type'] !== 'all') {
            $query->where('facility_type', $filters['facility_type']);
        }

        if (($filters['completeness'] ?? 'all') === 'complete') {
            $query->whereNotNull('latitude')->whereNotNull('longitude');
        } elseif (($filters['completeness'] ?? 'all') === 'unmapped') {
            $query->where(function ($sub) {
                $sub->whereNull('latitude')->orWhereNull('longitude');
            });
        }

        $sort = $filters['sort'] ?? 'name_asc';
        match ($sort) {
            'name_desc' => $query->orderByDesc('name'),
            'code_asc' => $query->orderBy('code'),
            'capacity_desc' => $query->orderByDesc('total_capacity'),
            'capacity_asc' => $query->orderBy('total_capacity'),
            'updated_desc', 'date_desc' => $query->orderByDesc('updated_at'),
            default => $query->orderBy('name'),
        };

        return $query->paginate($perPage);
    }

    public function create(User $actor, array $data, ?UploadedFile $photo = null): Location
    {
        $vendorId = ParkingDomainHelper::resolveCreateVendorId(
            $actor,
            isset($data['vendor_id']) && is_numeric($data['vendor_id']) ? (int) $data['vendor_id'] : null
        );

        $code = trim((string) ($data['location_code'] ?? $data['code'] ?? ''));
        if ($code === '') {
            $code = 'LOC-' . strtoupper(Str::random(6));
        }

        if (Location::withoutVendorScope()->where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'location_code' => ['Location code has already been taken.'],
            ]);
        }

        $slug = $this->generateUniqueSlug($data['slug'] ?? $data['name']);
        $photoPath = $photo ? $this->storePhoto($photo) : ($data['image_path'] ?? null);

        $location = DB::transaction(function () use ($vendorId, $code, $slug, $data, $photoPath, $actor) {
            $status = ParkingDomainHelper::normalizeLocationStatus((string) ($data['status'] ?? 'operational'));
            $is24Hours = (bool) ($data['is_24_hours'] ?? ($data['operating_hours'] ?? '') === '24 Hours');

            $location = Location::withoutVendorScope()->create([
                'vendor_id' => $vendorId,
                'code' => strtoupper($code),
                'name' => trim((string) $data['name']),
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'address' => trim((string) $data['address']),
                'city' => trim((string) $data['city']),
                'province' => $data['province'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'timezone' => $data['timezone'] ?? 'Asia/Jakarta',
                'opening_time' => $data['opening_time'] ?? null,
                'closing_time' => $data['closing_time'] ?? null,
                'operational_days' => $data['operational_days'] ?? config('parking.days_of_week'),
                'contact_phone' => $data['contact_phone'] ?? null,
                'contact_person' => $data['contact_person'] ?? null,
                'facility_type' => $data['facility_type'] ?? 'Commercial Mall',
                'zone' => $data['zone'] ?? null,
                'operating_hours_json' => [
                    'display' => $data['operating_hours'] ?? ($is24Hours ? '24 Hours' : (($data['opening_time'] ?? '06:00') . ' - ' . ($data['closing_time'] ?? '22:00'))),
                ],
                'is_24_hours' => $is24Hours,
                'supports_reservation' => (bool) ($data['supports_reservation'] ?? true),
                'supports_anpr' => (bool) ($data['supports_anpr'] ?? true),
                'supports_ev_charging' => (bool) ($data['supports_ev_charging'] ?? false),
                'total_capacity' => (int) ($data['total_capacity'] ?? 0),
                'status' => $status,
                'status_note' => $data['status_note'] ?? null,
                'image_path' => $photoPath,
            ]);

            $this->auditLogger->record(
                'location.created',
                $location,
                [],
                $location->only(['vendor_id', 'code', 'name', 'city', 'total_capacity', 'status']),
                $actor,
                $vendorId
            );

            return $location;
        });

        return $location->load('vendor')->loadCount(['parkingAreas', 'parkingGates', 'iotDevices']);
    }

    public function update(User $actor, Location $location, array $data, ?UploadedFile $photo = null): Location
    {
        $oldValues = $location->only([
            'code', 'name', 'city', 'province', 'latitude', 'longitude', 'total_capacity', 'status',
        ]);

        if (isset($data['total_capacity'])) {
            $requestedCapacity = (int) $data['total_capacity'];
            $allocatedAreas = (int) $location->parkingAreas()->sum('capacity');
            if ($requestedCapacity > 0 && $allocatedAreas > $requestedCapacity) {
                throw ValidationException::withMessages([
                    'total_capacity' => ["Total capacity ({$requestedCapacity}) cannot be smaller than allocated parking areas total ({$allocatedAreas})."],
                ]);
            }
        }

        $newCode = isset($data['location_code']) || isset($data['code'])
            ? strtoupper(trim((string) ($data['location_code'] ?? $data['code'])))
            : $location->code;

        if ($newCode !== $location->code && Location::withoutVendorScope()->where('code', $newCode)->where('id', '!=', $location->id)->exists()) {
            throw ValidationException::withMessages([
                'location_code' => ['Location code has already been taken.'],
            ]);
        }

        $newSlug = $location->slug;
        if (! empty($data['slug']) && $data['slug'] !== $location->slug) {
            $newSlug = $this->generateUniqueSlug((string) $data['slug'], $location->id);
        }

        $newPhotoPath = $location->image_path;
        if ($photo) {
            $newPhotoPath = $this->storePhoto($photo);
            if ($location->image_path && Storage::disk(config('parking.photo_upload.disk', 'public'))->exists($location->image_path)) {
                Storage::disk(config('parking.photo_upload.disk', 'public'))->delete($location->image_path);
            }
        }

        $updated = DB::transaction(function () use ($location, $data, $newCode, $newSlug, $newPhotoPath, $actor, $oldValues) {
            $is24Hours = array_key_exists('is_24_hours', $data)
                ? (bool) $data['is_24_hours']
                : ($location->is_24_hours || (($data['operating_hours'] ?? null) === '24 Hours'));

            $openingTime = $data['opening_time'] ?? $location->opening_time;
            $closingTime = $data['closing_time'] ?? $location->closing_time;

            $location->fill([
                // Never update vendor_id from non-platform request; preserve existing vendor ownership
                'code' => $newCode,
                'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $location->name,
                'slug' => $newSlug,
                'description' => array_key_exists('description', $data) ? $data['description'] : $location->description,
                'address' => array_key_exists('address', $data) ? trim((string) $data['address']) : $location->address,
                'city' => array_key_exists('city', $data) ? trim((string) $data['city']) : $location->city,
                'province' => array_key_exists('province', $data) ? $data['province'] : $location->province,
                'postal_code' => array_key_exists('postal_code', $data) ? $data['postal_code'] : $location->postal_code,
                'latitude' => array_key_exists('latitude', $data) ? $data['latitude'] : $location->latitude,
                'longitude' => array_key_exists('longitude', $data) ? $data['longitude'] : $location->longitude,
                'timezone' => $data['timezone'] ?? $location->timezone,
                'opening_time' => $openingTime,
                'closing_time' => $closingTime,
                'operational_days' => array_key_exists('operational_days', $data) ? $data['operational_days'] : $location->operational_days,
                'contact_phone' => array_key_exists('contact_phone', $data) ? $data['contact_phone'] : $location->contact_phone,
                'contact_person' => array_key_exists('contact_person', $data) ? $data['contact_person'] : $location->contact_person,
                'facility_type' => $data['facility_type'] ?? $location->facility_type,
                'zone' => array_key_exists('zone', $data) ? $data['zone'] : $location->zone,
                'operating_hours_json' => [
                    'display' => $data['operating_hours'] ?? ($is24Hours ? '24 Hours' : (($openingTime && $closingTime) ? "{$openingTime} - {$closingTime}" : ($location->operating_hours_json['display'] ?? '24 Hours'))),
                ],
                'is_24_hours' => $is24Hours,
                'supports_reservation' => array_key_exists('supports_reservation', $data) ? (bool) $data['supports_reservation'] : $location->supports_reservation,
                'supports_anpr' => array_key_exists('supports_anpr', $data) ? (bool) $data['supports_anpr'] : $location->supports_anpr,
                'supports_ev_charging' => array_key_exists('supports_ev_charging', $data) ? (bool) $data['supports_ev_charging'] : $location->supports_ev_charging,
                'total_capacity' => array_key_exists('total_capacity', $data) ? (int) $data['total_capacity'] : $location->total_capacity,
                'status' => array_key_exists('status', $data) ? ParkingDomainHelper::normalizeLocationStatus((string) $data['status']) : $location->status,
                'status_note' => array_key_exists('status_note', $data) ? $data['status_note'] : $location->status_note,
                'image_path' => $newPhotoPath,
            ]);

            $location->save();

            $this->auditLogger->record(
                'location.updated',
                $location,
                $oldValues,
                $location->only(['code', 'name', 'city', 'province', 'latitude', 'longitude', 'total_capacity', 'status']),
                $actor,
                $location->vendor_id
            );

            return $location;
        });

        return $updated->load('vendor')->loadCount(['parkingAreas', 'parkingGates', 'iotDevices']);
    }

    public function updateStatus(User $actor, Location $location, string $status, ?string $note = null): Location
    {
        $oldStatus = $location->status;
        $normalized = ParkingDomainHelper::normalizeLocationStatus($status);

        $location->update([
            'status' => $normalized,
            'status_note' => $note !== null ? $note : $location->status_note,
        ]);

        $this->auditLogger->record(
            'location.status_updated',
            $location,
            ['status' => $oldStatus],
            ['status' => $normalized, 'status_note' => $note],
            $actor,
            $location->vendor_id
        );

        return $location->fresh(['vendor']);
    }

    public function delete(User $actor, Location $location): void
    {
        $hasActiveSession = ParkingSession::withoutVendorScope()
            ->where('location_id', $location->id)
            ->where('status', 'active')
            ->exists();

        if ($hasActiveSession) {
            throw ValidationException::withMessages([
                'location' => ['Cannot delete location while active parking sessions are still in progress.'],
            ]);
        }

        DB::transaction(function () use ($actor, $location) {
            $oldValues = $location->only(['code', 'name', 'status', 'vendor_id']);
            $location->delete();

            $this->auditLogger->record(
                'location.deleted',
                $location,
                $oldValues,
                [],
                $actor,
                $location->vendor_id
            );
        });
    }

    protected function storePhoto(UploadedFile $photo): string
    {
        $disk = config('parking.photo_upload.disk', 'public');
        $directory = config('parking.photo_upload.directory', 'locations');

        return $photo->store($directory, $disk);
    }

    protected function generateUniqueSlug(string $source, ?int $ignoreLocationId = null): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'location-' . strtolower(Str::random(6));
        }

        $candidate = $base;
        $suffix = 1;
        while (
            Location::withoutVendorScope()
                ->withTrashed()
                ->where('slug', $candidate)
                ->when($ignoreLocationId, fn ($q) => $q->where('id', '!=', $ignoreLocationId))
                ->exists()
        ) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }
}
