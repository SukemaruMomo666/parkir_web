<?php

namespace App\Http\Requests\Api;

class UpdateParkingSlotRequest extends BaseParkingSlotRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
