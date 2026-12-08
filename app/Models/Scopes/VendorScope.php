<?php

namespace App\Models\Scopes;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class VendorScope implements Scope
{
    /**
     * Apply the tenant scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! app()->bound(TenantContext::class)) {
            return;
        }

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        if (! $context->isBypassed() && $context->hasVendor()) {
            $builder->where($model->qualifyColumn('vendor_id'), $context->getVendorId());
        }
    }
}
