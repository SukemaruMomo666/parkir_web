<?php

namespace App\Http\Requests\Api;

class StoreParkingSlotRequest extends BaseParkingSlotRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }
}
