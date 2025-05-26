<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryStoragesController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            GeneralParameterValidationParams::validateUserId()['rule'],
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
            'tracking' => [
                'nullable',
                'string',
                'bail',
            ],
            'container_id' => [
                'nullable',
                'string',
            ],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule'],
            'groupByContainer' => [
                'nullable',
                'integer',
            ],
            'commodityId' => [
                'nullable',
                'integer',
            ],
        ];
    }

    /**
     * 额外的自定义验证逻辑
     */
    protected function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($this->input('groupByContainer') == 1 && empty($this->input('commodityId'))) {
                $validator->errors()->add('commodityId', '商品ID必传');
            }
        });
    }
}
