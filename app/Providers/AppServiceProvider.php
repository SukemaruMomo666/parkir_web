<?php

namespace App\Providers;

use App\Models\AnprRecognition;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\Notification;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\SystemEvent;
use App\Models\Transaction;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Policies\AnprRecognitionPolicy;
use App\Policies\IoTDevicePolicy;
use App\Policies\LocationPolicy;
use App\Policies\NotificationPolicy;
use App\Policies\ParkingAreaPolicy;
use App\Policies\ParkingGatePolicy;
use App\Policies\ParkingRatePolicy;
use App\Policies\ParkingSessionPolicy;
use App\Policies\ParkingSlotPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ReservationPolicy;
use App\Policies\SystemEventPolicy;
use App\Policies\TransactionPolicy;
use App\Policies\VehiclePolicy;
use App\Policies\VendorPolicy;
use App\Services\IoT\Anpr\Contracts\AnprProviderInterface;
use App\Services\IoT\Anpr\SimulatedAnprProvider;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn () => new TenantContext());
        $this->app->singleton(AnprProviderInterface::class, SimulatedAnprProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Vendor::class, VendorPolicy::class);
        Gate::policy(Location::class, LocationPolicy::class);
        Gate::policy(ParkingArea::class, ParkingAreaPolicy::class);
        Gate::policy(ParkingSlot::class, ParkingSlotPolicy::class);
        Gate::policy(ParkingRate::class, ParkingRatePolicy::class);
        Gate::policy(ParkingSession::class, ParkingSessionPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);
        Gate::policy(Reservation::class, ReservationPolicy::class);
        Gate::policy(Notification::class, NotificationPolicy::class);
        Gate::policy(SystemEvent::class, SystemEventPolicy::class);
        Gate::policy(IoTDevice::class, IoTDevicePolicy::class);
        Gate::policy(AnprRecognition::class, AnprRecognitionPolicy::class);
        Gate::policy(ParkingGate::class, ParkingGatePolicy::class);
        Gate::policy(Vehicle::class, VehiclePolicy::class);

        RateLimiter::for('parking-api', function (Request $request) {
            $key = $request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinute(120)->by($key);
        });

        RateLimiter::for('payment-webhook', function (Request $request) {
            return Limit::perMinute(60)->by('webhook:' . $request->ip());
        });

        RateLimiter::for('iot-api', function (Request $request) {
            $key = $request->user()?->id ? 'iot-user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinute(120)->by($key);
        });

        RateLimiter::for('iot-device', function (Request $request) {
            $deviceId = trim((string) $request->header('X-Device-Id', ''));
            $key = $deviceId !== '' ? 'device:' . $deviceId : 'ip:' . $request->ip();

            return Limit::perMinute(180)->by($key);
        });
    }
}
