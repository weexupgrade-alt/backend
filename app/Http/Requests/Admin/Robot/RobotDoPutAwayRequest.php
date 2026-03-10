<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
use App\Http\Requests\Request;

class RobotDoPutAwayRequest extends Request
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
            'stocktake_id.required' => Helper::trans('robot-do-put-away.messages.stocktake-id-required'),
            'stocktake_id.numeric' => Helper::trans('robot-do-put-away.messages.stocktake-id-numeric'),
        ];
    }
}
