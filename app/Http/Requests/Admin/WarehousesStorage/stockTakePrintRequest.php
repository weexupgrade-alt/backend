<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\WarehouseEntriesStocktake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class stockTakePrintRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'stocktake_id' => [
                'required',
                'int',
            ],
        ];
    }
}