<?php

namespace App\Http\Requests;

use App\OutboundOrder;
use App\PackingMaterial;
use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PackingMaterialsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'chinese_name' => 'required',
            'english_name' => 'required',
            'charge' => 'required|numeric',
            'length' => 'required|numeric',
            'width' => 'required|numeric',
            'height' => 'required|numeric',
            'type' => [
                'required',
                Rule::in([
                    OutboundOrder::PACKAGE_TYPE_PLASTIC,
                    OutboundOrder::PACKAGE_TYPE_BUBBLE,
                    OutboundOrder::PACKAGE_TYPE_BOX,
                    PackingMaterial::TYPE_OTHER,
                ]),
            ],
            'currency' => [
                'required',
                Rule::in(Warehouse::getCurrencyList()),
            ],
        ];
    }
}
