<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\V1\AnprCaptureApiController;
use App\Http\Controllers\Api\V1\AnprRecognitionApiController;
use App\Http\Controllers\Api\V1\ControlCenterApiController;
use App\Http\Controllers\Api\V1\DeviceAuthApiController;
use App\Http\Controllers\Api\V1\IoTCommunicationApiController;
use App\Http\Controllers\Api\V1\IoTDeviceApiController;
use App\Http\Controllers\Api\V1\IoTGateControlApiController;
use App\Http\Controllers\Api\V1\LocationApiController;
use App\Http\Controllers\Api\V1\NotificationApiController;
use App\Http\Controllers\Api\V1\ParkingAreaApiController;
use App\Http\Controllers\Api\V1\ParkingAvailabilityApiController;
use App\Http\Controllers\Api\V1\ParkingDiscoveryApiController;
use App\Http\Controllers\Api\V1\ParkingGateApiController;
use App\Http\Controllers\Api\V1\ParkingRateApiController;
use App\Http\Controllers\Api\V1\ParkingSessionApiController;
use App\Http\Controllers\Api\V1\ParkingSlotApiController;
use App\Http\Controllers\Api\V1\ParkingTicketApiController;
use App\Http\Controllers\Api\V1\PaymentApiController;
use App\Http\Controllers\Api\V1\PaymentWebhookApiController;
use App\Http\Controllers\Api\V1\ReservationApiController;
use App\Http\Controllers\Api\V1\SystemEventApiController;
use App\Http\Controllers\Api\V1\TenantAccessApiController;
use App\Http\Controllers\Api\V1\VehicleApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| NusaPark Web Service API Routes
|--------------------------------------------------------------------------
|
| These routes are loaded by the application configuration with the "api"
| prefix and "api" middleware group applied.
|
*/

// Legacy / Postman Authentication Endpoints (preserved for backward compatibility)
Route::post('/login', [AuthController::class, 'login'])->name('api.login');

Route::middleware('auth.api')->group(function () {
    Route::get('/user', [AuthController::class, 'user'])->name('api.user');
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
});

// =========================================================================
// API V1: Centralized Authentication, RBAC, Multi-Tenant & Device Endpoints
// =========================================================================
Route::prefix('v1')->group(function () {
    // Centralized Auth V1 (Web AJAX, Desktop App, Flutter Mobile)
    Route::post('/auth/login', [AuthController::class, 'login'])->name('api.v1.auth.login');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->name('api.v1.auth.forgot-password');

    Route::middleware('auth.api')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'user'])->name('api.v1.auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
        Route::post('/auth/logout-all', [AuthController::class, 'logoutAll'])->name('api.v1.auth.logoutAll');
        Route::post('/auth/refresh', [AuthController::class, 'refresh'])->name('api.v1.auth.refresh');
        Route::get('/auth/tokens', [AuthController::class, 'tokens'])->name('api.v1.auth.tokens');
        Route::delete('/auth/tokens/{id}', [AuthController::class, 'revokeTokenById'])->name('api.v1.auth.tokens.revoke');

        // Driver Vehicle Management (existing V1 CRUD)
        Route::get('/vehicles', [VehicleApiController::class, 'index'])->name('api.v1.vehicles.index');
        Route::post('/vehicles', [VehicleApiController::class, 'store'])->name('api.v1.vehicles.store');
        Route::get('/vehicles/{id}', [VehicleApiController::class, 'show'])->name('api.v1.vehicles.show');
        Route::put('/vehicles/{id}', [VehicleApiController::class, 'update'])->name('api.v1.vehicles.update');
        Route::patch('/vehicles/{id}', [VehicleApiController::class, 'update'])->name('api.v1.vehicles.patch');
        Route::patch('/vehicles/{id}/default', [VehicleApiController::class, 'setDefault'])->name('api.v1.vehicles.default');
        Route::delete('/vehicles/{id}', [VehicleApiController::class, 'destroy'])->name('api.v1.vehicles.destroy');

        // Driver Scoped Sessions & Self-Service Gate Entry
        Route::prefix('driver')->middleware('permission:view_own_sessions')->group(function () {
            Route::get('/sessions', [TenantAccessApiController::class, 'driverSessions'])->name('api.v1.driver.sessions.index');
            Route::get('/sessions/{id}', [TenantAccessApiController::class, 'showDriverSession'])->name('api.v1.driver.sessions.show');
            Route::post('/parking-sessions/entry', [ParkingSessionApiController::class, 'driverEntry'])->name('api.v1.driver.sessions.entry');
            Route::get('/locations/{id}/gates', [ParkingSessionApiController::class, 'driverLocationGates'])->whereNumber('id')->name('api.v1.driver.locations.gates');
        });

        // Multi-Tenant Vendor Scoped Operations (Web, Desktop, Flutter)
        Route::prefix('vendor')->middleware('tenant')->group(function () {
            Route::get('/locations', [TenantAccessApiController::class, 'vendorLocations'])
                ->middleware('permission:view_vendor_dashboard|manage_locations');
            Route::post('/locations', [TenantAccessApiController::class, 'storeVendorLocation'])
                ->middleware('permission:manage_locations');

            Route::get('/transactions', [TenantAccessApiController::class, 'vendorTransactions'])
                ->middleware('permission:view_transactions|manage_transactions');
            Route::post('/transactions/{id}/reconcile', [TenantAccessApiController::class, 'reconcileTransaction'])
                ->middleware('permission:manage_transactions');

            Route::post('/gates/{id}/open', [TenantAccessApiController::class, 'openGate'])
                ->middleware('permission:open_gate');

            Route::get('/iot-devices', [TenantAccessApiController::class, 'vendorIotDevices'])
                ->middleware('permission:manage_iot_devices|manage_platform_iot');
            Route::get('/iot-devices/{id}', [TenantAccessApiController::class, 'showVendorIotDevice'])
                ->middleware('permission:manage_iot_devices|manage_platform_iot');
            Route::post('/iot-devices/{id}/credentials/rotate', [TenantAccessApiController::class, 'rotateDeviceCredential'])
                ->middleware('permission:manage_iot_devices|manage_platform_iot');
            Route::post('/iot-devices/{id}/credentials/{credentialId}/revoke', [TenantAccessApiController::class, 'revokeDeviceCredential'])
                ->middleware('permission:manage_iot_devices|manage_platform_iot');
        });

        // Platform Super Admin Scoped Operations
        Route::prefix('admin')->middleware(['tenant', 'permission:manage_vendors'])->group(function () {
            Route::get('/vendors', [TenantAccessApiController::class, 'adminVendors'])->name('api.v1.admin.vendors.index');
        });

        // Core Parking Management V1 Endpoints (Multi-Tenant & RBAC Enforced)
        Route::middleware('tenant')->group(function () {
            Route::get('/locations', [LocationApiController::class, 'index'])
                ->middleware('permission:view_vendor_dashboard|manage_locations|manage_all_locations|search_locations')
                ->name('api.v1.locations.index');
            Route::post('/locations', [LocationApiController::class, 'store'])
                ->middleware('permission:manage_locations|manage_all_locations')
                ->name('api.v1.locations.store');
            Route::get('/locations/{id}', [LocationApiController::class, 'show'])
                ->middleware('permission:view_vendor_dashboard|manage_locations|manage_all_locations|search_locations')
                ->name('api.v1.locations.show');
            Route::match(['put', 'patch'], '/locations/{id}', [LocationApiController::class, 'update'])
                ->middleware('permission:manage_locations|manage_all_locations')
                ->name('api.v1.locations.update');
            Route::delete('/locations/{id}', [LocationApiController::class, 'destroy'])
                ->middleware('permission:manage_locations|manage_all_locations')
                ->name('api.v1.locations.destroy');
            Route::get('/locations/{id}/areas', [LocationApiController::class, 'areas'])
                ->middleware('permission:view_vendor_dashboard|manage_locations|manage_parking_areas|manage_all_locations')
                ->name('api.v1.locations.areas');

            Route::get('/parking-areas', [ParkingAreaApiController::class, 'index'])
                ->middleware('permission:view_vendor_dashboard|manage_locations|manage_parking_areas|manage_all_locations')
                ->name('api.v1.parking-areas.index');
            Route::post('/parking-areas', [ParkingAreaApiController::class, 'store'])
                ->middleware('permission:manage_parking_areas|manage_locations|manage_all_locations')
                ->name('api.v1.parking-areas.store');
            Route::get('/parking-areas/{id}', [ParkingAreaApiController::class, 'show'])
                ->middleware('permission:view_vendor_dashboard|manage_locations|manage_parking_areas|manage_all_locations')
                ->name('api.v1.parking-areas.show');
            Route::match(['put', 'patch'], '/parking-areas/{id}', [ParkingAreaApiController::class, 'update'])
                ->middleware('permission:manage_parking_areas|manage_locations|manage_all_locations')
                ->name('api.v1.parking-areas.update');
            Route::delete('/parking-areas/{id}', [ParkingAreaApiController::class, 'destroy'])
                ->middleware('permission:manage_parking_areas|manage_locations|manage_all_locations')
                ->name('api.v1.parking-areas.destroy');

            Route::get('/parking-slots', [ParkingSlotApiController::class, 'index'])
                ->middleware('permission:view_vendor_dashboard|manage_parking_slots|manage_parking_areas|manage_all_locations')
                ->name('api.v1.parking-slots.index');
            Route::post('/parking-slots', [ParkingSlotApiController::class, 'store'])
                ->middleware('permission:manage_parking_slots|manage_parking_areas|manage_all_locations')
                ->name('api.v1.parking-slots.store');
            Route::get('/parking-slots/{id}', [ParkingSlotApiController::class, 'show'])
                ->middleware('permission:view_vendor_dashboard|manage_parking_slots|manage_parking_areas|manage_all_locations')
                ->name('api.v1.parking-slots.show');
            Route::match(['put', 'patch'], '/parking-slots/{id}', [ParkingSlotApiController::class, 'update'])
                ->middleware('permission:manage_parking_slots|manage_parking_areas|manage_all_locations')
                ->name('api.v1.parking-slots.update');
            Route::delete('/parking-slots/{id}', [ParkingSlotApiController::class, 'destroy'])
                ->middleware('permission:manage_parking_slots|manage_all_locations')
                ->name('api.v1.parking-slots.destroy');

            Route::get('/parking-gates', [ParkingGateApiController::class, 'index'])
                ->middleware('permission:view_vendor_dashboard|manage_gates|open_gate|manage_platform_iot|manage_all_locations')
                ->name('api.v1.parking-gates.index');
            Route::post('/parking-gates', [ParkingGateApiController::class, 'store'])
                ->middleware('permission:manage_gates|manage_all_locations')
                ->name('api.v1.parking-gates.store');
            Route::get('/parking-gates/{id}', [ParkingGateApiController::class, 'show'])
                ->middleware('permission:view_vendor_dashboard|manage_gates|open_gate|manage_platform_iot|manage_all_locations')
                ->name('api.v1.parking-gates.show');
            Route::match(['put', 'patch'], '/parking-gates/{id}', [ParkingGateApiController::class, 'update'])
                ->middleware('permission:manage_gates|manage_all_locations')
                ->name('api.v1.parking-gates.update');
            Route::delete('/parking-gates/{id}', [ParkingGateApiController::class, 'destroy'])
                ->middleware('permission:manage_gates|manage_all_locations')
                ->name('api.v1.parking-gates.destroy');
            Route::post('/gates/{id}/commands', [ParkingGateApiController::class, 'issueManualCommand'])
                ->whereNumber('id')
                ->middleware('permission:open_gate')
                ->name('api.v1.gates.commands.store');

            Route::get('/parking-rates', [ParkingRateApiController::class, 'index'])
                ->middleware('permission:view_vendor_dashboard|manage_parking_rates|manage_all_locations')
                ->name('api.v1.parking-rates.index');
            Route::post('/parking-rates', [ParkingRateApiController::class, 'store'])
                ->middleware('permission:manage_parking_rates|manage_all_locations')
                ->name('api.v1.parking-rates.store');
            Route::get('/parking-rates/{id}', [ParkingRateApiController::class, 'show'])
                ->middleware('permission:view_vendor_dashboard|manage_parking_rates|manage_all_locations')
                ->name('api.v1.parking-rates.show');
            Route::match(['put', 'patch'], '/parking-rates/{id}', [ParkingRateApiController::class, 'update'])
                ->middleware('permission:manage_parking_rates|manage_all_locations')
                ->name('api.v1.parking-rates.update');
            Route::delete('/parking-rates/{id}', [ParkingRateApiController::class, 'destroy'])
                ->middleware('permission:manage_parking_rates|manage_all_locations')
                ->name('api.v1.parking-rates.destroy');
            Route::get('/parking-rates/{id}/histories', [ParkingRateApiController::class, 'histories'])
                ->middleware('permission:view_vendor_dashboard|manage_parking_rates|manage_all_locations')
                ->name('api.v1.parking-rates.histories');

            Route::get('/parking-map/markers', [ParkingAvailabilityApiController::class, 'markers'])
                ->middleware('permission:view_vendor_dashboard|manage_locations|manage_all_locations|search_locations')
                ->name('api.v1.parking-map.markers');
        });

        // Phase 5: Parking Session, Ticket, Pricing & Payment Engine Endpoints
        Route::middleware(['tenant', 'throttle:parking-api'])->group(function () {
            Route::post('/parking-sessions/entry', [ParkingSessionApiController::class, 'entry'])
                ->middleware('permission:manage_parking_sessions')
                ->name('api.v1.parking-sessions.entry');
            Route::get('/parking-sessions/active', [ParkingSessionApiController::class, 'active'])
                ->middleware('permission:view_parking_sessions|manage_parking_sessions|view_own_sessions')
                ->name('api.v1.parking-sessions.active');
            Route::get('/parking-sessions/{id}', [ParkingSessionApiController::class, 'show'])
                ->whereNumber('id')
                ->middleware('permission:view_parking_sessions|manage_parking_sessions|view_own_sessions')
                ->name('api.v1.parking-sessions.show');
            Route::get('/parking-sessions/{id}/estimate', [ParkingSessionApiController::class, 'estimate'])
                ->whereNumber('id')
                ->middleware('permission:view_parking_sessions|manage_parking_sessions|view_own_sessions')
                ->name('api.v1.parking-sessions.estimate');
            Route::post('/parking-sessions/{id}/calculate', [ParkingSessionApiController::class, 'calculate'])
                ->whereNumber('id')
                ->middleware('permission:manage_parking_sessions|view_own_sessions')
                ->name('api.v1.parking-sessions.calculate');
            Route::post('/parking-sessions/{id}/exit', [ParkingSessionApiController::class, 'exit'])
                ->whereNumber('id')
                ->middleware('permission:manage_parking_sessions|view_own_sessions')
                ->name('api.v1.parking-sessions.exit');
            Route::patch('/parking-sessions/{id}/plate', [ParkingSessionApiController::class, 'correctPlate'])
                ->whereNumber('id')
                ->middleware('permission:manage_parking_sessions')
                ->name('api.v1.parking-sessions.correct-plate');

            Route::get('/tickets/{token}/validate', [ParkingTicketApiController::class, 'validateTicket'])
                ->where('token', '[A-Za-z0-9._-]+')
                ->middleware('permission:view_parking_sessions|manage_parking_sessions|view_own_sessions|open_gate')
                ->name('api.v1.tickets.validate');

            Route::get('/payments', [PaymentApiController::class, 'index'])
                ->middleware('permission:view_own_transactions|make_payments|view_transactions|manage_transactions')
                ->name('api.v1.payments.index');
            Route::post('/payments', [PaymentApiController::class, 'store'])
                ->middleware('permission:make_payments|manage_transactions|manage_parking_sessions')
                ->name('api.v1.payments.store');
            Route::get('/payments/{id}', [PaymentApiController::class, 'show'])
                ->whereNumber('id')
                ->middleware('permission:view_own_transactions|make_payments|view_transactions|manage_transactions')
                ->name('api.v1.payments.show');

            // Phase 9: Parking Discovery, Real-Time Availability & Reservations
            Route::get('/parking/locations', [ParkingDiscoveryApiController::class, 'locations'])
                ->middleware('permission:search_locations|view_vendor_dashboard|manage_locations|manage_all_locations')
                ->name('api.v1.parking.locations.index');
            Route::get('/parking/locations/{id}/availability', [ParkingDiscoveryApiController::class, 'availability'])
                ->whereNumber('id')
                ->middleware('permission:search_locations|view_vendor_dashboard|manage_locations|manage_parking_slots|manage_all_locations')
                ->name('api.v1.parking.locations.availability');
            Route::get('/parking/locations/{id}/rates', [ParkingDiscoveryApiController::class, 'rates'])
                ->whereNumber('id')
                ->middleware('permission:search_locations|view_vendor_dashboard|manage_locations|manage_parking_rates|manage_all_locations')
                ->name('api.v1.parking.locations.rates');

            Route::post('/reservations', [ReservationApiController::class, 'store'])
                ->middleware('permission:create_reservations|manage_parking_sessions')
                ->name('api.v1.reservations.store');
            Route::get('/reservations', [ReservationApiController::class, 'index'])
                ->middleware('permission:create_reservations|view_own_sessions|view_parking_sessions|manage_parking_sessions')
                ->name('api.v1.reservations.index');
            Route::get('/reservations/{id}', [ReservationApiController::class, 'show'])
                ->whereNumber('id')
                ->middleware('permission:create_reservations|view_own_sessions|view_parking_sessions|manage_parking_sessions')
                ->name('api.v1.reservations.show');
            Route::post('/reservations/{id}/cancel', [ReservationApiController::class, 'cancel'])
                ->whereNumber('id')
                ->middleware('permission:create_reservations|manage_parking_sessions')
                ->name('api.v1.reservations.cancel');
            Route::post('/reservations/{id}/check-in', [ReservationApiController::class, 'checkIn'])
                ->whereNumber('id')
                ->middleware('permission:manage_parking_sessions|open_gate')
                ->name('api.v1.reservations.check-in');
            Route::get('/reservations/{id}/ticket', [ReservationApiController::class, 'ticket'])
                ->whereNumber('id')
                ->middleware('permission:create_reservations|view_own_sessions|view_parking_sessions|manage_parking_sessions')
                ->name('api.v1.reservations.ticket');

            // Phase 10: Centralized Notifications & Event Center API V1
            Route::get('/notifications', [NotificationApiController::class, 'index'])
                ->name('api.v1.notifications.index');
            Route::get('/notifications/unread-count', [NotificationApiController::class, 'unreadCount'])
                ->name('api.v1.notifications.unread-count');
            Route::patch('/notifications/{id}/read', [NotificationApiController::class, 'markRead'])
                ->whereNumber('id')
                ->name('api.v1.notifications.read');
            Route::post('/notifications/read-all', [NotificationApiController::class, 'markAllRead'])
                ->name('api.v1.notifications.read-all');
            Route::get('/notifications/preferences', [NotificationApiController::class, 'preferences'])
                ->name('api.v1.notifications.preferences');
            Route::put('/notifications/preferences', [NotificationApiController::class, 'updatePreferences'])
                ->name('api.v1.notifications.preferences.update');
            Route::get('/events', [SystemEventApiController::class, 'index'])
                ->name('api.v1.events.index');
        });

        // Phase 6: IoT Device Management API (Human / Admin / Vendor Portal / Desktop / Mobile)
        Route::prefix('iot/devices')->middleware(['tenant', 'throttle:iot-api'])->group(function () {
            Route::post('/register', [IoTDeviceApiController::class, 'register'])
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.iot.devices.register');
            Route::get('/', [IoTDeviceApiController::class, 'index'])
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.iot.devices.index');
            Route::get('/{id}', [IoTDeviceApiController::class, 'show'])
                ->whereNumber('id')
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.iot.devices.show');
            Route::match(['put', 'patch'], '/{id}', [IoTDeviceApiController::class, 'update'])
                ->whereNumber('id')
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.iot.devices.update');
            Route::delete('/{id}', [IoTDeviceApiController::class, 'destroy'])
                ->whereNumber('id')
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.iot.devices.destroy');
            Route::post('/{id}/credentials/rotate', [IoTDeviceApiController::class, 'rotateCredential'])
                ->whereNumber('id')
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.iot.devices.credentials.rotate');
            Route::delete('/{id}/credentials/{credentialId}', [IoTDeviceApiController::class, 'revokeCredential'])
                ->whereNumber('id')
                ->whereNumber('credentialId')
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.iot.devices.credentials.revoke');
        });

        // Phase 8: ANPR Recognition History, Manual Review & Authorized Image Viewing
        Route::prefix('anpr')->middleware(['tenant', 'throttle:iot-api'])->group(function () {
            Route::get('/recognitions', [AnprRecognitionApiController::class, 'index'])
                ->middleware('permission:view_parking_sessions|manage_parking_sessions|manage_iot_devices|manage_gates|manage_platform_iot|manage_own_vehicles|view_own_sessions')
                ->name('api.v1.anpr.recognitions.index');
            Route::get('/recognitions/{id}', [AnprRecognitionApiController::class, 'show'])
                ->whereNumber('id')
                ->middleware('permission:view_parking_sessions|manage_parking_sessions|manage_iot_devices|manage_gates|manage_platform_iot|manage_own_vehicles|view_own_sessions')
                ->name('api.v1.anpr.recognitions.show');
            Route::get('/recognitions/{id}/image', [AnprRecognitionApiController::class, 'image'])
                ->whereNumber('id')
                ->middleware('permission:view_parking_sessions|manage_parking_sessions|manage_iot_devices|manage_gates|manage_platform_iot|manage_own_vehicles|view_own_sessions')
                ->name('api.v1.anpr.recognitions.image');
            Route::post('/recognitions/{id}/review', [AnprRecognitionApiController::class, 'review'])
                ->whereNumber('id')
                ->middleware('permission:manage_iot_devices|manage_gates|manage_parking_sessions|open_gate|manage_platform_iot')
                ->name('api.v1.anpr.recognitions.review');
            Route::get('/vehicles/{plate}', [AnprRecognitionApiController::class, 'vehicleHistory'])
                ->middleware('permission:view_parking_sessions|manage_parking_sessions|manage_iot_devices|manage_gates|manage_platform_iot|manage_own_vehicles|view_own_sessions')
                ->name('api.v1.anpr.vehicles.history');
        });

        // Phase 11: NusaPark Desktop Control Center V1 Endpoints
        Route::prefix('control-center')->middleware(['tenant', 'throttle:iot-api'])->group(function () {
            Route::get('/overview', [ControlCenterApiController::class, 'overview'])
                ->middleware('permission:view_platform_dashboard|view_vendor_dashboard|manage_platform_iot|manage_iot_devices')
                ->name('api.v1.control-center.overview');
            Route::get('/gates', [ControlCenterApiController::class, 'gates'])
                ->middleware('permission:view_platform_dashboard|view_vendor_dashboard|manage_gates|open_gate|manage_platform_iot|manage_iot_devices')
                ->name('api.v1.control-center.gates');
            Route::get('/devices/{id}/commands', [ControlCenterApiController::class, 'deviceCommands'])
                ->whereNumber('id')
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.control-center.devices.commands');
            Route::get('/network', [ControlCenterApiController::class, 'network'])
                ->middleware('permission:view_platform_dashboard|view_vendor_dashboard|manage_platform_iot|manage_iot_devices|manage_api')
                ->name('api.v1.control-center.network');
            Route::get('/integrations', [ControlCenterApiController::class, 'integrations'])
                ->middleware('permission:view_platform_dashboard|manage_vendors|manage_vendor_settings|manage_api')
                ->name('api.v1.control-center.integrations.index');
            Route::post('/integrations', [ControlCenterApiController::class, 'storeIntegration'])
                ->middleware('permission:manage_vendors|manage_vendor_settings|manage_api')
                ->name('api.v1.control-center.integrations.store');
            Route::patch('/integrations/{id}', [ControlCenterApiController::class, 'updateIntegration'])
                ->whereNumber('id')
                ->middleware('permission:manage_vendors|manage_vendor_settings|manage_api')
                ->name('api.v1.control-center.integrations.update');
            Route::get('/integrations/{id}/logs', [ControlCenterApiController::class, 'integrationLogs'])
                ->whereNumber('id')
                ->middleware('permission:view_platform_dashboard|manage_vendors|manage_vendor_settings|manage_api')
                ->name('api.v1.control-center.integrations.logs');
            Route::get('/api-monitor', [ControlCenterApiController::class, 'apiMonitor'])
                ->middleware('permission:view_platform_dashboard|manage_api|view_audit_logs|manage_platform_iot|manage_iot_devices')
                ->name('api.v1.control-center.api-monitor');
            Route::get('/remote-support/devices/{id}', [ControlCenterApiController::class, 'remoteSupportDevice'])
                ->whereNumber('id')
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.control-center.remote-support.device');
            Route::post('/remote-support/devices/{id}/notes', [ControlCenterApiController::class, 'storeTechnicianNote'])
                ->whereNumber('id')
                ->middleware('permission:manage_iot_devices|manage_platform_iot')
                ->name('api.v1.control-center.remote-support.notes.store');
        });
    });

    // Public Payment Gateway Webhooks (protected by HMAC cryptographic verification + rate limit)
    Route::post('/webhooks/payments/{provider}', [PaymentWebhookApiController::class, 'handle'])
        ->middleware('throttle:payment-webhook')
        ->name('api.v1.webhooks.payments.handle');

    // Phase 6: IoT Device Authenticated Endpoints (ESP32-S3 / Edge Controllers)
    Route::prefix('iot/devices')->middleware(['auth.device', 'throttle:iot-device'])->group(function () {
        Route::post('/heartbeat', [IoTCommunicationApiController::class, 'heartbeat'])
            ->name('api.v1.iot.devices.heartbeat');
        Route::post('/telemetry', [IoTCommunicationApiController::class, 'telemetry'])
            ->name('api.v1.iot.devices.telemetry');
        Route::post('/logs', [IoTCommunicationApiController::class, 'logs'])
            ->name('api.v1.iot.devices.logs');
        Route::get('/config', [IoTCommunicationApiController::class, 'config'])
            ->name('api.v1.iot.devices.config');
        Route::get('/commands', [IoTCommunicationApiController::class, 'commands'])
            ->name('api.v1.iot.devices.commands');
        Route::post('/commands/{id}/acknowledge', [IoTCommunicationApiController::class, 'acknowledgeCommand'])
            ->whereNumber('id')
            ->name('api.v1.iot.devices.commands.acknowledge');
        Route::post('/commands/{id}/result', [IoTCommunicationApiController::class, 'reportCommandResult'])
            ->whereNumber('id')
            ->name('api.v1.iot.devices.commands.result');
        Route::post('/qr-scan', [IoTCommunicationApiController::class, 'qrScan'])
            ->name('api.v1.iot.devices.qr-scan');
    });

    // Phase 7: IoT Gate Control Automation Endpoints (ESP32-S3 / Entry & Exit Controllers)
    Route::prefix('iot/gates')->middleware(['auth.device', 'throttle:iot-device'])->group(function () {
        Route::post('/vehicle-detected', [IoTGateControlApiController::class, 'vehicleDetected'])
            ->name('api.v1.iot.gates.vehicle-detected');
        Route::post('/anpr-result', [IoTGateControlApiController::class, 'anprResult'])
            ->name('api.v1.iot.gates.anpr-result');
        Route::post('/scan-ticket', [IoTGateControlApiController::class, 'scanTicket'])
            ->name('api.v1.iot.gates.scan-ticket');
        Route::post('/scan-reservation', [IoTGateControlApiController::class, 'scanReservation'])
            ->name('api.v1.iot.gates.scan-reservation');
        Route::post('/sensor-events', [IoTGateControlApiController::class, 'sensorEvents'])
            ->name('api.v1.iot.gates.sensor-events');
        Route::get('/{id}/status', [IoTGateControlApiController::class, 'gateStatus'])
            ->whereNumber('id')
            ->name('api.v1.iot.gates.status');
    });

    // Phase 8: IoT ANPR Image Capture Upload (ESP32-S3 CAM OV5640)
    Route::prefix('iot/anpr')->middleware(['auth.device', 'throttle:iot-device'])->group(function () {
        Route::post('/captures', [AnprCaptureApiController::class, 'store'])
            ->name('api.v1.iot.anpr.captures.store');
    });

    // Existing IoT Device Authenticated Endpoints (preserved for backward compatibility)
    Route::prefix('iot')->middleware('auth.device')->group(function () {
        Route::post('/heartbeat', [DeviceAuthApiController::class, 'heartbeat'])->name('api.v1.iot.heartbeat');
        Route::post('/events', [DeviceAuthApiController::class, 'recordEvent'])->name('api.v1.iot.events');
    });
});

// Desktop App IoT Heartbeat Sync (Bearer Token via auth.api)
Route::middleware('auth.api')->post('/v1/iot/desktop-heartbeat', function (\Illuminate\Http\Request $request) {
    $user = $request->user();
    $localIp = $request->input('local_ip');
    $deviceCode = $request->input('device_code');

    $query = \App\Models\IoTDevice::query();
    if ($user && $user->resolvedVendorId()) {
        $query->where('vendor_id', $user->resolvedVendorId());
    }

    $device = $query->where(function ($q) use ($localIp, $deviceCode) {
        if ($localIp) {
            $q->orWhere('local_ip', $localIp);
        }
        if ($deviceCode) {
            $q->orWhere('device_code', $deviceCode);
        }
    })->first();

    if (!$device) {
        return response()->json(['message' => 'IoT device not found for this vendor.'], 404);
    }

    $device->update([
        'connection_status' => \App\Enums\DeviceConnectionStatus::ONLINE,
        'operational_status' => \App\Enums\DeviceOperationalStatus::HEALTHY,
        'last_seen_at' => now(),
        'last_heartbeat_at' => now(),
        'uptime_seconds' => (int) $request->input('uptime_seconds', $device->uptime_seconds ?? 0),
        'metadata_json' => array_merge($device->metadata_json ?? [], [
            'rssi' => $request->input('rssi'),
            'free_heap' => $request->input('free_heap'),
            'free_psram' => $request->input('free_psram'),
            'gate_state' => $request->input('gate_state'),
            'magnet_detected' => $request->input('magnet_detected'),
            'camera_ready' => $request->input('camera_ready'),
        ]),
    ]);

    return response()->json([
        'status' => 'ok',
        'device_code' => $device->device_code,
        'local_ip' => $device->local_ip,
        'connection_status' => 'online',
    ]);
})->name('api.v1.iot.desktop-heartbeat');
