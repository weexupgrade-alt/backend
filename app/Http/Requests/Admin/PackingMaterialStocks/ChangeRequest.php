<?php

namespace App\Http\Requests\Admin\PackingMaterialStocks;

use App\Http\Requests\Request;

class ChangeRequest extends Request
{
    public function rules()
    {
        return [
            'packing_material_stocks_id' => 'required',
            'quantity' => 'required|integer|min:-9999999|max:9999999',
        ];
    }
}
