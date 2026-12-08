<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParkingTicket extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'vendor_id',
        'location_id',
        'parking_session_id',
        'ticket_code',
        'qr_token',
        'qr_payload',
        'barcode_value',
        'status',
        'issued_at',
        'expires_at',
        'scanned_at',
        'used_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'scanned_at' => 'datetime',
            'used_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return in_array(strtolower((string) $this->status), ['issued', 'active'], true);
    }

    public function isUsed(): bool
    {
        return in_array(strtolower((string) $this->status), ['used', 'completed'], true);
    }

    public function isCancelled(): bool
    {
        return strtolower((string) $this->status) === 'cancelled';
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function parkingSession(): BelongsTo
    {
        return $this->belongsTo(ParkingSession::class);
    }
}
