<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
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
            'order_id.required' => Helper::trans('robot.create-order-transfer.order-id-required'),
            'order_id.numeric' => Helper::trans('robot.create-order-transfer.order-id-numeric'),
            'item_id.required' => Helper::trans('robot.create-order-transfer.item-id-required'),
            'item_id.numeric' => Helper::trans('robot.create-order-transfer.item-id-numeric'),
        ];
    }
}
