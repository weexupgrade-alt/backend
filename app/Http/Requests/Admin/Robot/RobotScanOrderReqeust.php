<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
use Illuminate\Foundation\Http\FormRequest;

class RobotScanOrderReqeust extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'query' => 'required|alpha_dash',
        ];
    }

    public function messages()
    {
        return [
            'query.required' => Helper::trans('robot.scan-order.query-required'),
            'query.alpha_dash' => Helper::trans('robot.scan-order.query-alpha-dash'),
        ];
    }
}
