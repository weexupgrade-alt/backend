<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;

class RobotDoPutAwayRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'stocktake_id' => 'required|numeric'
        ];
    }

    public function messages()
    {
        return [
            'stocktake_id.required' => '任务ID必须填写',
            'stocktake_id.numeric' => '任务ID格式不正确',
        ];
    }
}
