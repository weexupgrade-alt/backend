<?php

namespace App\Services\Business\InboundOrder\PutAway\Validator;

use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;

class CommodityPutAwayValidate
{
    public static function rules(): array
    {
        return array_merge(
            StorageManager::validateShelvesArray(),
            GeneralParameterValidationParams::validateWarehouseIdRequired()['rule'],
        );
    }

    public static function messages(): array
    {
        return array_merge(
            StorageManager::validateShelvesErrorMessageArray(),
            GeneralParameterValidationParams::validateWarehouseIdRequired()['message'],
        );
    }
}
