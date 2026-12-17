<?php

namespace App\Domaine\Business\Facturation;

use App\Models\FacturationParam;

class FacturationParamBusiness
{
    /**
     * @param array<string, mixed> $data
     */
    public static function updateParams(array $data): FacturationParam
    {
        return FacturationParam::updateOrCreate([], $data);
    }
}
