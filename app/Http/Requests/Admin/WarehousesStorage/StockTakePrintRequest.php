<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use Illuminate\Foundation\Http\FormRequest;

class StockTakePrintRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'stocktake_id' => [
                'required',
                'numeric',
            ],
        ];
    }
}
