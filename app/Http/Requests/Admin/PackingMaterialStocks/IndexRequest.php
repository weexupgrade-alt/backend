<?php

namespace App\Http\Requests\Admin\PackingMaterialStocks;

use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules()
    {
        return [
            'packing_material_id' => 'required',
            'warehouse_id' => 'nullable',
        ];
    }
}
