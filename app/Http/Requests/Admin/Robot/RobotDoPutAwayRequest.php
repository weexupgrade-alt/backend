<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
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
            'stocktake_id.required' => Helper::trans('robot-do-put-away.messages.stocktake-id-required'),
            'stocktake_id.numeric' => Helper::trans('robot-do-put-away.messages.stocktake-id-numeric'),
        ];
    }
}
