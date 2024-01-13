<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;

class RobotCreateOrderTransferRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'order_id' => 'required|numeric',
            'item_id' => 'required|numeric'
        ];
    }

    public function messages()
    {
        return [
            'order_id.required' => '订单ID必须填写',
            'order_id.numeric' => '订单ID格式不正确',
            'item_id.required' => '商品ID必须填写',
            'item_id.numeric' => '商品ID格式不正确',
        ];
    }
}
