<?php

namespace App\Models\Concerns;

use App\Models\Scopes\VendorScope;
use App\Models\Vendor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToVendor
{
    public static function bootBelongsToVendor(): void
    {
        static::addGlobalScope(new VendorScope());

        static::creating(function (Model $model): void {
            if (! empty($model->vendor_id) || ! app()->bound(TenantContext::class)) {
                return;
            }

            /** @var TenantContext $context */
            $context = app(TenantContext::class);

            if (! $context->isBypassed() && $context->hasVendor()) {
                $model->setAttribute('vendor_id', $context->getVendorId());
            }
        });
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function scopeForVendor(Builder $query, int|Vendor $vendor): Builder
    {
        $vendorId = $vendor instanceof Vendor ? $vendor->id : $vendor;

        return $query->withoutGlobalScope(VendorScope::class)
            ->where($this->qualifyColumn('vendor_id'), $vendorId);
    }

    public function scopeWithoutVendorScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(VendorScope::class);
    }
}
