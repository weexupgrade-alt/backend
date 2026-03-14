<?php

namespace App\Http\Requests\Admin\WarehouseCommoditiesController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Warehouse;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rule = [
            'barCode' => [
                'nullable',
                'string',
            ],
            'isEnabled' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'chineseName' => [
                'nullable',
                'string',
            ],
            'englishName' => [
                'nullable',
                'string',
            ],
            'orderBy' => [
                'nullable',
                'string',
            ],
            'orderDir' => [
                Rule::in(['asc','desc']),
            ],
            'contianer_id' => [
                'nullable',
                'integer',
            ],
            'storage_area' => [
                'nullable',
                Rule::in([Warehouse::AREA_RACK,Warehouse::AREA_STACK]),
            ],
        ];

        return array_merge(
            $rule,
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule'],
            GeneralParameterValidationParams::validateUserId()['rule']
        );
    }
}
