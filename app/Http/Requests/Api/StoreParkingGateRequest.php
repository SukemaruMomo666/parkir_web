<?php

namespace App\Http\Requests\Api;

class StoreParkingGateRequest extends BaseParkingGateRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }
}
