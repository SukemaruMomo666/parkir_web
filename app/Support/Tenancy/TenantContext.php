<?php

namespace App\Support\Tenancy;

use App\Models\User;
use App\Models\Vendor;

class TenantContext
{
    protected ?Vendor $vendor = null;

    protected ?int $vendorId = null;

    protected bool $bypassed = false;

    protected ?User $actor = null;

    public function setVendor(?Vendor $vendor): self
    {
        $this->vendor = $vendor;
        $this->vendorId = $vendor?->id;

        return $this;
    }

    public function setVendorId(?int $vendorId): self
    {
        $this->vendorId = $vendorId;
        if ($vendorId === null) {
            $this->vendor = null;
        } elseif ($this->vendor && $this->vendor->id !== $vendorId) {
            $this->vendor = null;
        }

        return $this;
    }

    public function getVendor(): ?Vendor
    {
        if ($this->vendor === null && $this->vendorId !== null) {
            $this->vendor = Vendor::find($this->vendorId);
        }

        return $this->vendor;
    }

    public function getVendorId(): ?int
    {
        return $this->vendorId;
    }

    public static function vendorId(): ?int
    {
        return app()->bound(self::class) ? app(self::class)->getVendorId() : null;
    }

    public function setActor(?User $user): self
    {
        $this->actor = $user;

        return $this;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function bypass(bool $bypass = true): self
    {
        $this->bypassed = $bypass;

        return $this;
    }

    public function isBypassed(): bool
    {
        return $this->bypassed;
    }

    public function hasVendor(): bool
    {
        return $this->vendorId !== null;
    }

    public function reset(): self
    {
        $this->vendor = null;
        $this->vendorId = null;
        $this->bypassed = false;
        $this->actor = null;

        return $this;
    }
}
