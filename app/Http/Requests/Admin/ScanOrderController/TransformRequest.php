<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use Illuminate\Foundation\Http\FormRequest;
use App\Rules\SnowflakeId;

class TransformRequest extends FormRequest
{
    public function rules(): array
    {
        $rules['id'] = [
            'required',
            'integer',
            new SnowflakeId('id'),
            'bail',
        ];
        $rules['actual_weight'] =[
            'required',
            'numeric',
            'min:1',
            'max:999999'
        ];
        $dimensionRule = [
            'nullable',
            'numeric',
            'min:1',
            'max:999999'
        ];
        $rules['actual_length'] = $dimensionRule;
        $rules['actual_width'] = $dimensionRule;
        $rules['actual_height'] = $dimensionRule;
        
        return $rules;
    }
}
