<?php

namespace App\Http\Requests\Admin\CommodityDiscardController;

use App\AdminRole;
use App\Rules\SnowflakeId;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'state' => [
                'nullable',
                'integer',
            ],
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateUserIdBig['rule'],
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule']
        );
    }
}
