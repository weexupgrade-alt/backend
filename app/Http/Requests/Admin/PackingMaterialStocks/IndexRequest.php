<?php

namespace App\Http\Requests\Admin\PackingMaterialStocks;

use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules()
    {
        return [
            'packing_material_id' => 'required',
            'warehouse_id' => 'nullable',
        ];
    }
}
