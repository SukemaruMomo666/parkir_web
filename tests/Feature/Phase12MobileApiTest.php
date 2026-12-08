<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\TransactionStatus;
use App\Models\Location;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase12MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected User $driver1;

    protected User $driver2;

    protected User $vendorOwnerA;

    protected string $driver1Token;

    protected string $driver2Token;

    protected string $ownerAToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-mob-a',
            'name' => 'PT Alpha Mobile',
            'slug' => 'pt-alpha-mob',
            'city' => 'Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-mob-b',
            'name' => 'PT Beta Mobile',
            'slug' => 'pt-beta-mob',
            'city' => 'Bandung',
            'status' => 'active',
        ]);

        $rbac = app(RbacService::class);
        $tokens = app(ApiTokenService::class);

        $this->driver1 = User::create([
            'name' => 'Driver One Mobile',
            'email' => 'driver1.mob@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver1, RoleRegistry::ROLE_DRIVER);
        $this->driver1Token = $tokens->issueToken($this->driver1, 'mob-d1', ['*'], 'flutter')['plain_text_token'];

        $this->driver2 = User::create([
            'name' => 'Driver Two Mobile',
            'email' => 'driver2.mob@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver2, RoleRegistry::ROLE_DRIVER);
        $this->driver2Token = $tokens->issueToken($this->driver2, 'mob-d2', ['*'], 'flutter')['plain_text_token'];

        $this->vendorOwnerA = User::create([
            'name' => 'Vendor Owner Mobile',
            'email' => 'owner.mob@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokens->issueToken($this->vendorOwnerA, 'mob-va', ['*'], 'flutter', null, $this->vendorA->id)['plain_text_token'];
    }

    public function test_01_payments_index_enforces_strict_driver_and_vendor_isolation(): void
    {
        $locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'MOB-LOC-A',
            'name' => 'Plaza Mobile A',
            'slug' => 'plaza-mobile-a',
            'address' => 'Jl. Sudirman 1',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'total_capacity' => 20,
            'status' => 'operational',
        ]);
        $locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'MOB-LOC-B',
            'name' => 'Plaza Mobile B',
            'slug' => 'plaza-mobile-b',
            'address' => 'Jl. Asia Afrika 2',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'total_capacity' => 20,
            'status' => 'operational',
        ]);

        $methodId = PaymentMethod::query()->value('id');

        $tx1 = Transaction::withoutVendorScope()->create([
            'transaction_reference' => 'TX-MOB-1',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $locA->id,
            'user_id' => $this->driver1->id,
            'payment_method_id' => $methodId,
            'gross_amount' => 10000,
            'platform_fee_amount' => 1000,
            'vendor_net_amount' => 9000,
            'currency' => 'IDR',
            'status' => TransactionStatus::Pending,
        ]);
        Payment::withoutVendorScope()->create([
            'payment_reference' => 'PAY-MOB-1',
            'idempotency_key' => 'idem-mob-1',
            'transaction_id' => $tx1->id,
            'vendor_id' => $this->vendorA->id,
            'location_id' => $locA->id,
            'payment_method_id' => $methodId,
            'gateway_provider' => 'sandbox',
            'amount' => 10000,
            'status' => PaymentStatus::Pending,
        ]);

        $tx2 = Transaction::withoutVendorScope()->create([
            'transaction_reference' => 'TX-MOB-2',
            'vendor_id' => $this->vendorB->id,
            'location_id' => $locB->id,
            'user_id' => $this->driver2->id,
            'payment_method_id' => $methodId,
            'gross_amount' => 25000,
            'platform_fee_amount' => 2500,
            'vendor_net_amount' => 22500,
            'currency' => 'IDR',
            'status' => TransactionStatus::Paid,
        ]);
        Payment::withoutVendorScope()->create([
            'payment_reference' => 'PAY-MOB-2',
            'idempotency_key' => 'idem-mob-2',
            'transaction_id' => $tx2->id,
            'vendor_id' => $this->vendorB->id,
            'location_id' => $locB->id,
            'payment_method_id' => $methodId,
            'gateway_provider' => 'sandbox',
            'amount' => 25000,
            'status' => PaymentStatus::Settled,
        ]);

        // Driver 1 only sees PAY-MOB-1
        $resD1 = $this->withToken($this->driver1Token)->getJson('/api/v1/payments')->assertOk();
        $this->assertCount(1, $resD1->json('data'));
        $resD1->assertJsonPath('data.0.payment_reference', 'PAY-MOB-1');

        // Vendor A only sees vendorA payments (PAY-MOB-1), never vendorB (PAY-MOB-2)
        $resVA = $this->withToken($this->ownerAToken)->getJson('/api/v1/payments')->assertOk();
        $this->assertCount(1, $resVA->json('data'));
        $resVA->assertJsonPath('data.0.payment_reference', 'PAY-MOB-1');
    }

    public function test_02_forgot_password_validates_email_and_responds_safely_without_user_enumeration(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'not-an-email'])
            ->assertStatus(422);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $this->driver1->email])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown-person@example.com'])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }
}
