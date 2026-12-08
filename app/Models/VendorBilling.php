<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorBilling extends Model
{
    use BelongsToVendor;

    protected $table = 'vendor_billing';

    protected $fillable = [
        'vendor_id',
        'subscription_id',
        'invoice_id',
        'billing_cycle',
        'period_start',
        'period_end',
        'subscription_amount',
        'platform_commission_amount',
        'tax_amount',
        'total_due',
        'paid_amount',
        'status',
        'due_date',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'subscription_amount' => 'integer',
            'platform_commission_amount' => 'integer',
            'tax_amount' => 'integer',
            'total_due' => 'integer',
            'paid_amount' => 'integer',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
