<?php

namespace App\Services\Parking;

use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vendor;

final class ParkingWebPresenter
{
    public static function vendorTenant(?User $actor): array
    {
        $vendor = null;
        if ($actor && $actor->resolvedVendorId()) {
            $vendor = Vendor::find($actor->resolvedVendorId());
        }

        if ($vendor) {
            return [
                'id' => $vendor->id,
                'code' => $vendor->code,
                'company_name' => $vendor->name,
                'legal_name' => $vendor->legal_name ?? $vendor->name,
                'city' => $vendor->city ?? 'Jakarta',
                'province' => $vendor->province ?? 'DKI Jakarta',
            ];
        }

        return [
            'id' => 0,
            'code' => 'UNASSIGNED',
            'company_name' => $actor?->name ? "{$actor->name} Organization" : 'NusaPark Tenant',
            'legal_name' => 'NusaPark Operator Tenant',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
        ];
    }

    public static function vendorLocation(Location $loc, array $avail = []): array
    {
        $managed = (int) ($avail['managed_slots'] ?? 0);
        $occupied = (int) ($avail['occupied_slots'] ?? 0);
        $available = (int) ($avail['available_slots'] ?? ($loc->status === 'operational' && $managed > 0 ? $managed : 0));
        $capacity = (int) ($loc->total_capacity > 0 ? $loc->total_capacity : $managed);
        $occBase = $managed > 0 ? $managed : max(1, $capacity);
        $occRate = ($managed > 0 || $occupied > 0) ? round(($occupied / $occBase) * 100, 1) : 0.0;

        $parkingTypes = [];
        if ($loc->relationLoaded('parkingAreas') && $loc->parkingAreas->isNotEmpty()) {
            $categories = $loc->parkingAreas->pluck('vehicle_category')->filter()->unique()->values();
            $labels = config('parking.vehicle_categories', []);
            foreach ($categories as $cat) {
                $parkingTypes[] = $labels[$cat] ?? ucfirst((string) $cat);
            }
        }
        if (empty($parkingTypes)) {
            $parkingTypes = $loc->supports_ev_charging ? ['Car', 'Motorcycle', 'EV Hub'] : ['Car', 'Motorcycle'];
        }

        $gatesCount = (int) ($loc->parking_gates_count ?? ($loc->relationLoaded('parkingGates') ? $loc->parkingGates->count() : 0));
        $devicesCount = (int) ($loc->iot_devices_count ?? ($loc->relationLoaded('iotDevices') ? $loc->iotDevices->count() : 0));

        return [
            'id' => (string) $loc->id,
            'db_id' => $loc->id,
            'vendor_id' => $loc->vendor_id,
            'code' => $loc->code,
            'name' => $loc->name,
            'slug' => $loc->slug,
            'description' => $loc->description,
            'address' => $loc->address,
            'city' => $loc->city,
            'province' => $loc->province ?? '',
            'postal_code' => $loc->postal_code ?? '',
            'latitude' => $loc->latitude !== null ? (float) $loc->latitude : null,
            'longitude' => $loc->longitude !== null ? (float) $loc->longitude : null,
            'coordinates' => $loc->hasValidCoordinates() ? [
                'lat' => (float) $loc->latitude,
                'lng' => (float) $loc->longitude,
            ] : null,
            'timezone' => $loc->timezone ?? 'Asia/Jakarta',
            'opening_time' => $loc->opening_time,
            'closing_time' => $loc->closing_time,
            'operating_hours' => $loc->operatingHoursLabel(),
            'operational_days' => $loc->operational_days ?? config('parking.days_of_week'),
            'contact_person' => $loc->contact_person ?? 'Site Supervisor',
            'contact_phone' => $loc->contact_phone ?? '-',
            'facility_type' => $loc->facility_type ?? 'Commercial Mall',
            'zone' => $loc->zone ?? 'Main Zone',
            'total_capacity' => $capacity,
            'managed_slots' => $managed,
            'occupied' => $occupied,
            'available' => $available,
            'occupancy_rate' => $occRate,
            'areas_count' => (int) ($loc->parking_areas_count ?? 0),
            'gates_count' => $gatesCount,
            'gates_online' => $gatesCount,
            'cameras_count' => $devicesCount,
            'cameras_online' => $devicesCount,
            'parking_types' => $parkingTypes,
            'status' => ParkingDomainHelper::locationVendorLabel($loc->status),
            'status_slug' => $loc->status,
            'issue_notice' => $loc->status === 'attention' ? ($loc->status_note ?: 'Facility requires inspection.') : null,
            'status_note' => $loc->status_note,
            'photo_url' => $loc->photoUrl(),
            'last_updated' => $loc->updated_at?->diffForHumans() ?? 'Synced',
        ];
    }

    public static function vendorArea(ParkingArea $area, array $avail = []): array
    {
        $managed = (int) ($avail['managed_slots'] ?? ($area->parking_slots_count ?? 0));
        $occupied = (int) ($avail['occupied_slots'] ?? 0);
        $available = (int) ($avail['available_slots'] ?? ($area->status === 'active' ? $managed : 0));

        return [
            'id' => (string) $area->id,
            'db_id' => $area->id,
            'facility_id' => (string) $area->location_id,
            'facility_name' => $area->location?->name ?? 'Facility',
            'location_id' => $area->location_id,
            'code' => $area->code,
            'name' => $area->name,
            'description' => $area->description ?? 'Designated parking area.',
            'vehicle_category' => $area->vehicle_category ?? 'car',
            'vehicle_category_label' => config('parking.vehicle_categories.' . ($area->vehicle_category ?? 'car'), 'Standard Car'),
            'floor' => $area->floor_label ?? 'Ground Floor',
            'type' => $area->zone_type ?? 'regular',
            'gates_assigned' => $area->gates_assigned ?? '-',
            'capacity' => (int) $area->capacity,
            'managed_slots' => $managed,
            'occupied' => $occupied,
            'reserved' => (int) ($avail['reserved_slots'] ?? 0),
            'available' => $available,
            'status' => ParkingDomainHelper::areaVendorLabel($area->status),
            'status_slug' => $area->status,
            'last_updated' => $area->updated_at?->diffForHumans() ?? 'Synced',
        ];
    }

    public static function vendorSlot(ParkingSlot $slot): array
    {
        $occStatus = strtolower((string) $slot->occupancy_status);
        $opStatus = match (true) {
            ! $slot->is_active || $occStatus === 'disabled' => 'Decommissioned',
            $occStatus === 'maintenance' => 'Maintenance',
            $occStatus === 'reserved' => 'Reserved',
            default => 'Operational',
        };

        $category = match ($slot->vehicle_type) {
            'car' => 'standard',
            default => $slot->vehicle_type,
        };

        $activeSession = $slot->relationLoaded('activeSessions') ? $slot->activeSessions->first() : null;
        $sensor = $slot->relationLoaded('sensor') ? $slot->sensor : null;

        return [
            'id' => (string) $slot->id,
            'db_id' => $slot->id,
            'facility_id' => (string) $slot->location_id,
            'facility_name' => $slot->location?->name ?? 'Facility',
            'area_id' => (string) $slot->parking_area_id,
            'area_name' => $slot->parkingArea?->name ?? 'Area #' . $slot->parking_area_id,
            'floor' => $slot->parkingArea?->floor_label ?? 'Ground Floor',
            'code' => $slot->slot_code,
            'slot_number' => $slot->slot_number ?? $slot->slot_code,
            'row' => $slot->slot_number ?: 'Bay',
            'category' => $category,
            'vehicle_category' => $slot->vehicle_type,
            'category_label' => config('parking.vehicle_categories.' . $slot->vehicle_type, ucfirst((string) $slot->vehicle_type)),
            'operational_status' => $opStatus,
            'occupancy_status' => ucfirst($occStatus),
            'status' => $occStatus,
            'is_active' => (bool) $slot->is_active,
            'is_reservable' => (bool) $slot->is_reservable,
            'iot_device_id' => $slot->iot_device_id,
            'sensor_id' => $sensor?->device_code ?? ($slot->iot_device_id ? "DEV-{$slot->iot_device_id}" : 'UNASSIGNED'),
            'sensor_status' => $sensor ? ucfirst((string) ($sensor->connection_status?->value ?? $sensor->connection_status)) : 'Not Linked',
            'last_heartbeat' => $sensor?->last_seen_at?->diffForHumans() ?? 'N/A',
            'maintenance_note' => $slot->maintenance_note,
            'vehicle' => $activeSession ? [
                'plate' => $activeSession->plate_number,
                'type' => ucfirst((string) $activeSession->vehicle_type),
                'entry_time' => $activeSession->entered_at?->format('H:i') ?? '-',
                'duration' => $activeSession->entered_at?->diffForHumans(null, true) ?? '-',
            ] : null,
            'last_updated' => $slot->last_status_changed_at?->diffForHumans() ?? ($slot->updated_at?->diffForHumans() ?? 'Synced'),
        ];
    }

    public static function vendorGate(ParkingGate $gate, ?int $todayCycles = null): array
    {
        $device = $gate->relationLoaded('associatedDevice') ? $gate->associatedDevice : null;
        if (! $device && $gate->relationLoaded('iotDevices')) {
            $device = $gate->iotDevices->first();
        }
        $conn = $device
            ? $device->computedConnectionStatus()->value
            : strtolower((string) ($gate->connection_status ?? 'offline'));

        $latestCmd = $gate->relationLoaded('latestCommand') ? $gate->latestCommand : null;

        return [
            'id' => (string) $gate->id,
            'db_id' => $gate->id,
            'vendor_id' => $gate->vendor_id,
            'facility_id' => (string) $gate->location_id,
            'facility_name' => $gate->location?->name ?? 'Location #' . $gate->location_id,
            'area_id' => $gate->parking_area_id ? (string) $gate->parking_area_id : null,
            'area_name' => $gate->parkingArea?->name ?? 'All Facility Lanes',
            'associated_device_id' => $gate->associated_device_id,
            'code' => $gate->code,
            'name' => $gate->name,
            'lane_name' => $gate->lane_name ?? 'Main Access Lane',
            'direction' => $gate->direction,
            'barrier_type' => $gate->barrier_type ?? 'Servo SG90 Barrier',
            'barrier_model' => $gate->barrier_type ?? 'NusaPark Controller',
            'description' => $gate->description,
            'controller_id' => $device?->device_code ?? 'CTRL-' . $gate->code,
            'ip_address' => $device?->local_ip ?? '192.168.10.x',
            'connectivity' => ucfirst($conn),
            'connection_status' => $conn,
            'ping_latency_ms' => $conn === 'online' ? 18 : ($conn === 'degraded' ? 220 : 0),
            'last_heartbeat' => $gate->last_activity_at?->diffForHumans() ?? ($device?->last_seen_at?->diffForHumans() ?? 'No recent signal'),
            'last_updated_at' => ($gate->last_activity_at ?? $device?->last_heartbeat_at ?? $device?->last_seen_at ?? $gate->updated_at)?->setTimezone('Asia/Jakarta')->format('d M Y, H:i:s') . ' WIB',
            'operational_status' => ParkingDomainHelper::gateOperationalLabel($gate->operational_status),
            'operational_status_slug' => $gate->operational_status,
            'barrier_position' => $gate->barrier_state ?? 'closed',
            'vehicle_present' => (bool) $gate->vehicle_present,
            'servo_status' => $gate->servo_status ?? ($gate->barrier_state === 'open' ? 'open' : 'closed'),
            'sensor_status' => $gate->sensor_status ?? ($gate->vehicle_present ? 'triggered' : 'clear'),
            'camera_status' => $gate->camera_status ?? 'ready',
            'qr_scanner_status' => $gate->qr_scanner_status ?? 'ready',
            'lcd_status' => $gate->lcd_status ?? 'ready',
            'last_command' => $latestCmd ? [
                'id' => $latestCmd->id,
                'command_uuid' => $latestCmd->command_uuid,
                'command_type' => $latestCmd->command_type,
                'status' => $latestCmd->status?->value ?? $latestCmd->status,
                'issued_at' => $latestCmd->issued_at?->setTimezone('Asia/Jakarta')->format('d M Y, H:i:s') . ' WIB',
                'executed_at' => $latestCmd->executed_at?->setTimezone('Asia/Jakarta')->format('d M Y, H:i:s') . ' WIB',
                'error_message' => $latestCmd->error_message,
            ] : null,
            'fault_description' => $gate->operational_status === 'fault' ? ($gate->description ?: 'Gate sensor alert') : null,
            'loop_detector_a' => $gate->vehicle_present ? 'Vehicle Present' : 'Clear',
            'safety_beam' => 'Aligned',
            'today_cycles' => $todayCycles ?? 0,
            'total_lifetime_cycles' => 0,
        ];
    }

    public static function vendorRate(ParkingRate $rate): array
    {
        return [
            'id' => (string) $rate->id,
            'db_id' => $rate->id,
            'location_id' => $rate->location_id,
            'location_name' => $rate->location?->name ?? 'Location #' . $rate->location_id,
            'parking_area_id' => $rate->parking_area_id,
            'area_name' => $rate->parkingArea?->name ?? 'All Areas (Location-wide)',
            'name' => $rate->name,
            'description' => $rate->description,
            'vehicle_category' => $rate->vehicle_type,
            'vehicle_category_label' => config('parking.vehicle_categories.' . $rate->vehicle_type, ucfirst((string) $rate->vehicle_type)),
            'pricing_model' => $rate->pricing_model,
            'pricing_model_label' => config('parking.pricing_models.' . $rate->pricing_model, ucfirst((string) $rate->pricing_model)),
            'base_duration_minutes' => (int) $rate->base_duration_minutes,
            'base_fee' => (int) $rate->base_fee,
            'hourly_fee' => (int) $rate->hourly_fee,
            'daily_max_fee' => $rate->daily_max_fee !== null ? (int) $rate->daily_max_fee : null,
            'grace_period_minutes' => (int) $rate->grace_period_minutes,
            'reservation_fee' => (int) $rate->reservation_fee,
            'applicable_days' => $rate->applicable_days ?? [],
            'is_active' => (bool) $rate->is_active,
            'effective_from' => $rate->effective_from?->format('Y-m-d\TH:i'),
            'effective_until' => $rate->effective_until?->format('Y-m-d\TH:i'),
            'histories_count' => (int) ($rate->histories_count ?? 0),
            'updated_at' => $rate->updated_at?->diffForHumans() ?? 'Synced',
        ];
    }

    public static function adminLocation(Location $loc, array $avail = []): array
    {
        $managed = (int) ($avail['managed_slots'] ?? 0);
        $occupied = (int) ($avail['occupied_slots'] ?? 0);
        $available = (int) ($avail['available_slots'] ?? ($loc->status === 'operational' && $managed > 0 ? $managed : 0));
        $capacity = (int) ($loc->total_capacity > 0 ? $loc->total_capacity : $managed);

        return [
            'id' => (string) $loc->id,
            'db_id' => $loc->id,
            'vendor_id' => (string) $loc->vendor_id,
            'vendor_name' => $loc->vendor?->name ?? 'Unassigned Vendor',
            'vendor_code' => $loc->vendor?->code ?? '',
            'vendor_tier' => 'Enterprise Partner',
            'code' => $loc->code,
            'name' => $loc->name,
            'description' => $loc->description,
            'facility_type' => $loc->facility_type ?? 'Commercial Mall',
            'address' => $loc->address,
            'city' => $loc->city,
            'province' => $loc->province ?? '-',
            'postal_code' => $loc->postal_code ?? '',
            'coordinates' => $loc->hasValidCoordinates() ? [
                'lat' => (float) $loc->latitude,
                'lng' => (float) $loc->longitude,
            ] : null,
            'total_capacity' => $capacity,
            'managed_slots' => $managed,
            'occupied' => $occupied,
            'available' => $available,
            'areas_count' => (int) ($loc->parking_areas_count ?? 0),
            'gates_count' => (int) ($loc->parking_gates_count ?? 0),
            'cameras_count' => (int) ($loc->iot_devices_count ?? 0),
            'operating_hours' => $loc->operatingHoursLabel(),
            'contact_phone' => $loc->contact_phone ?? '-',
            'contact_person' => $loc->contact_person ?? '-',
            'status' => ParkingDomainHelper::locationAdminLabel($loc->status),
            'status_slug' => $loc->status,
            'status_note' => $loc->status_note ?: 'Telemetry synchronized.',
            'last_telemetry_at' => $loc->updated_at?->diffForHumans() ?? 'Synced',
            'created_at' => $loc->created_at?->format('d M Y, H:i') ?? '-',
        ];
    }
}
