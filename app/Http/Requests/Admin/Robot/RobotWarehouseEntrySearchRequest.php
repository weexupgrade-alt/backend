<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
use App\Http\Requests\Request;

class RobotWarehouseEntrySearchRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'id' => 'required|string'
        ];
    }

    public function messages()
    {
        return [
            'id.required' => Helper::trans('robot-warehouse-entry.messages.id-required'),
            'id.alpha_num' => Helper::trans('robot-warehouse-entry.messages.id-alpha-num'),
        ];
    }
}
