<?php

namespace App\Http\Requests\Api;

class StoreParkingAreaRequest extends BaseParkingAreaRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }
}
