<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\WarehouseEntriesStocktake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetStockTakeRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->tracking) { // 退仓计划，是按照 tracking 来获得清点记录的，所以只需要确保有传：source_type 和 tracking
            return [
                'source_type' => [
                    'required',
                    'string',
                    Rule::in(WarehouseEntriesStocktake::getSourceList())
                ],
                'tracking' => [
                    'required',
                    'string',
                ],
            ];
        } else {
            return [
                'source_type' => [
                    'required',
                    'string',
                    Rule::in(WarehouseEntriesStocktake::getSourceList())
                ],
                'source_id' => [
                    'required',
                    'numeric'
                ],
                'order_id' => [
                    'nullable',
                    'string',
                ],
            ];
        }
    }
}
