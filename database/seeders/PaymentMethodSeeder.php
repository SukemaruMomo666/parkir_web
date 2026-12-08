<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $methods = [
            ['code' => 'qris', 'name' => 'QRIS Instant Pay', 'provider' => 'qris_national', 'processing_type' => 'qr_code', 'is_active' => true],
            ['code' => 'ewallet', 'name' => 'E-Wallet Direct', 'provider' => 'midtrans', 'processing_type' => 'redirect', 'is_active' => false],
            ['code' => 'nfc_card', 'name' => 'Prepaid Card at Exit Barrier', 'provider' => 'edc_terminal', 'processing_type' => 'on_site', 'is_active' => true],
            ['code' => 'auto_pay', 'name' => 'Automatic Gate Clearance', 'provider' => 'nusapark_autopay', 'processing_type' => 'automatic', 'is_active' => true],
            ['code' => 'cash', 'name' => 'Cash / Attendant POS', 'provider' => 'manual', 'processing_type' => 'manual', 'is_active' => true],
        ];

        foreach ($methods as $method) {
            PaymentMethod::withoutVendorScope()->updateOrCreate(
                ['vendor_id' => null, 'code' => $method['code']],
                $method
            );
        }
    }
}
