<?php

namespace App\Http\Requests;

use App\Commodity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CommodityRequest extends FormRequest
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
        $rules = Commodity::$rules;

        if ($this->method() == 'PUT') {
            $rules['SKU'] = Rule::unique('v2_commodities')->ignore($this->commodity->id);
        }

        return $rules;
    }
}
