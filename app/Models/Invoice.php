<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'invoice_number',
        'vendor_id',
        'user_id',
        'transaction_id',
        'subscription_id',
        'invoice_type',
        'subtotal',
        'tax_amount',
        'total_amount',
        'status',
        'due_date',
        'paid_at',
        'line_items_json',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
            'line_items_json' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
