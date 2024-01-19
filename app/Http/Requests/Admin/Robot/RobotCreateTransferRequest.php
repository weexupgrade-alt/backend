<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;

class RobotCreateTransferRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'storage_id' => 'required|numeric'
        ];
    }

    public function messages()
    {
        return [
            'storage_id.required' => '储位ID必须填写',
            'storage_id.numeric' => '储位ID格式不正确',
        ];
    }
}
