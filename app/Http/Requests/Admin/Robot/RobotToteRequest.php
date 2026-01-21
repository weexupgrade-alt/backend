<?php

namespace App\Http\Requests\Admin\Robot;

use App\Http\Requests\Request;

class RobotToteRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'warehouse_id' => 'numeric|gt:0|nullable',
            'type_id' => 'numeric|gt:0|nullable',
            'tote_sn' => 'alpha_dash|nullable',
            'active' => 'boolean',
        ];
    }
}
