<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class CreateScatterdDeduceReuqest extends FormRequest
{
    public function rules()
    {
        $rules = [
            'commodity_id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('commodity_id'),
            ],
            'count' => [
                'required',
                'integer',
                'bail',
            ],
            'is_preprocess' => 'nullable|boolean',
            'entry_id' => [
                'required_if:is_preprocess,true',
                'string',
            ],
            'box_id' => [
                'required_if:is_preprocess,true',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateWarehouseId['rule']
        );
    }


    public function messages()
    {
        return [
                'entry_id.required_with' => '预处理零星下架，入库单不能为空',
                'box_id.required_with' => '预处理零星下架，入库单箱子号不能为空',
            ];
    }
}
