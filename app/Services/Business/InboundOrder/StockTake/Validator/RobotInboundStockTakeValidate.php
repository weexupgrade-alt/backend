<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

use App\Helper;
use App\Http\Requests\Admin\WarehousesStorage\StockTakeRequest;

class RobotInboundStockTakeValidate
{
    public static function rules(): array
    {
        $parentRequest = new StockTakeRequest();
        return array_merge_recursive(
            $parentRequest->rules(),
            [
                'tote_id' => ['required', 'numeric'],
                'commodities.*.bin_id' => [
                    'required',
                    'numeric',
                ],
            ]
        );
    }

    public static function messages(): array
    {
        $parentRequest = new StockTakeRequest();
        return array_merge_recursive(
            $parentRequest->messages(),
            [
                'tote_id.required' => Helper::trans('robot-warehouse-entry-stocktake.messages.tote-id-required'),
                'commodities.*.bin_id.required' => Helper::trans('robot-warehouse-entry-stocktake.messages.bin-id-required'),
                'commodities.*.bin_id.numeric' => Helper::trans('robot-warehouse-entry-stocktake.messages.bin-id-numeric'),
            ]
        );
    }
}
