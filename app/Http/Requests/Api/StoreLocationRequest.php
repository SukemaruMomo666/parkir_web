<?php

namespace App\Http\Requests\Api;

class StoreLocationRequest extends BaseLocationRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }
}
