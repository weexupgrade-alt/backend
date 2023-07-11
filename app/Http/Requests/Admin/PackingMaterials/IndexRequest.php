<?php

namespace App\Http\Requests\Admin\PackingMaterials;

use App\Warehouse;
use Illuminate\Validation\Rule;

class IndexRequest extends \Illuminate\Foundation\Http\FormRequest
{
    public function rules()
    {
        return [
            'currency' => [
                'string',
                Rule::in(Warehouse::getCurrencyList()),
            ],
        ];
    }
}
