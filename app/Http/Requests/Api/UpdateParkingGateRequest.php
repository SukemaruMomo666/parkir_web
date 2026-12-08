<?php

namespace App\Http\Requests\Api;

class UpdateParkingGateRequest extends BaseParkingGateRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
