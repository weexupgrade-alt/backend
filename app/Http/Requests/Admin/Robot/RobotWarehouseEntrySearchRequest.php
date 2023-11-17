<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;

class RobotWarehouseEntrySearchRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'id' => 'required|alpha_num'
        ];
    }

    public function messages()
    {
        return [
            'id.required' => '头程单号必须填写',
            'id.alpha_num' => '头程单号格式不正确',
        ];
    }
}
