<?php

namespace App\Http\Requests\Api;

class UpdateParkingAreaRequest extends BaseParkingAreaRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
