<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ShopifySkuRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            '*.shopifyId' => 'required|numeric',
            '*.SKU' => 'required|letters|max:20|unique:commodities',
            '*.declareEnglishName' => 'required|string',
            '*.declareChineseName' => 'required|string',
            '*.declareValue' => 'required',
            '*.weight' => 'required|numeric',
            '*.length' => 'required|numeric',
            '*.width' => 'required|numeric',
            '*.height' => 'required|numeric',
            '*.image' => 'nullable|string',
            '*.hsCode' => 'nullable',
            '*.description' => 'nullable',
            '*.provenance' => 'nullable',
            '*.url' => 'nullable',
            '*.hasBattery' => 'required',
            '*.state' => 'required',
        ];
    }
}
