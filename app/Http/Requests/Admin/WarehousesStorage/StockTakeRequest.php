<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\WarehouseEntriesStocktake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockTakeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'source_id' => [
                'required',
                'int',
            ],
            'source_type' => [
                'required',
                'string',
                Rule::in(WarehouseEntriesStocktake::getSourceList())
            ],
            'commodities' => [
                'required',
                'array',
            ],
            'container_standard' => [
                'string',
            ],
            'has_live_unloading_charge' => [
                'bool',
            ],
        ];
    }
}
