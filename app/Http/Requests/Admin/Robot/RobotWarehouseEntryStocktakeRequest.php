<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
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
            'tote_id.required' => Helper::trans('robot-warehouse-entry-stocktake.messages.tote-id-required'),
            'commodities.*.bin_id.required' => Helper::trans('robot-warehouse-entry-stocktake.messages.bin-id-required'),
            'commodities.*.bin_id.numeric' => Helper::trans('robot-warehouse-entry-stocktake.messages.bin-id-numeric'),
        ];
        return array_merge_recursive($parentMessages, $subMessages);
    }
}
