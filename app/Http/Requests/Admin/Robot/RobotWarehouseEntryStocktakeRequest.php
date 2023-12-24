<?php

namespace App\Http\Requests\Admin\Robot;

use App\Http\Requests\Admin\WarehousesStorage\StockTakeRequest;

class RobotWarehouseEntryStocktakeRequest extends StockTakeRequest
{
    public function rules(): array
    {
        $parentRules = parent::rules();
        $subRules = [
            'tote_id' => ['required', 'numeric'],
            'commodities.*.bin_id' => [
                'required',
                'numeric',
            ],
        ];
        return array_merge_recursive($parentRules, $subRules);
    }
    public function messages(): array
    {
        $parentMessages = parent::messages();
        $subMessages = [
            'tote_id.required' => '请选择料箱',
            'commodities.*.bin_id.required' => '料箱格ID字段必须传递',
            'commodities.*.bin_id.numeric' => '料箱格ID字段格式错误',
        ];
        return array_merge_recursive($parentMessages, $subMessages);
    }
}
