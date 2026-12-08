<?php

namespace App\Models;

use App\Enums\NotificationCategory;
use App\Enums\NotificationPriority;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'user_id',
        'vendor_id',
        'location_id',
        'system_event_id',
        'portal_scope',
        'category',
        'priority',
        'title',
        'message',
        'reference_type',
        'reference_id',
        'dedupe_key',
        'action_url',
        'is_read',
        'delivery_channel',
        'delivery_status',
        'read_at',
        'archived_at',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'category' => NotificationCategory::class,
            'priority' => NotificationPriority::class,
            'is_read' => 'boolean',
            'read_at' => 'datetime',
            'archived_at' => 'datetime',
            'metadata_json' => 'array',
        ];
    }

    public function scopeForDriver(Builder $query, int|User $user): Builder
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $query->withoutVendorScope()
            ->where('portal_scope', 'driver')
            ->where('user_id', $userId);
    }

    public function scopeForActor(Builder $query, User $actor): Builder
    {
        $base = $query->withoutVendorScope();

        if ($actor->isSuperAdmin()) {
            return $base->where('user_id', $actor->id)
                ->orWhere(function ($q) {
                    $q->where('portal_scope', 'admin')->whereNull('user_id');
                });
        }

        if ($actor->isVendor()) {
            $vendorId = $actor->resolvedVendorId();

            return $base->where('user_id', $actor->id)
                ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId));
        }

        return $base->where('user_id', $actor->id);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function systemEvent(): BelongsTo
    {
        return $this->belongsTo(SystemEvent::class);
    }
}
