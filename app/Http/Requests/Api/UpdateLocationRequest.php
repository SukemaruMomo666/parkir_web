<?php

namespace App\Http\Requests\Api;

class UpdateLocationRequest extends BaseLocationRequest
{
    protected function isUpdate(): bool
    {
        return true;
    }
}
