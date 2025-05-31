<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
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
