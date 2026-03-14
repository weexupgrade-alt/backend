<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\Http\Requests\Request;

class StockTakePrintRequest extends Request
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
