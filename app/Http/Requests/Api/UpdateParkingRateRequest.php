<?php

namespace App\Http\Requests\Api;

class UpdateParkingRateRequest extends BaseParkingRateRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
