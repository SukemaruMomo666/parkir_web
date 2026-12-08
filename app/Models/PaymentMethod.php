<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'vendor_id',
        'code',
        'name',
        'provider',
        'processing_type',
        'is_active',
        'config_json',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'config_json' => 'array',
        ];
    }

    public function scopePlatformGlobal(Builder $query): Builder
    {
        return $query->withoutVendorScope()->whereNull('vendor_id')->where('is_active', true);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
