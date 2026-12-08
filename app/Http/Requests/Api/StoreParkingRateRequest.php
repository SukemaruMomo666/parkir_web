<?php

namespace App\Http\Requests\Api;

class StoreParkingRateRequest extends BaseParkingRateRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }
}
