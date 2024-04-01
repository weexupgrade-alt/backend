<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\WarehouseEntriesStocktake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetStockTakeRequest extends FormRequest
{
    public function rules(): array
    {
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
