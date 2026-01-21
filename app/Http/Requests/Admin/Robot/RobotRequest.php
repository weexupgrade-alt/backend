<?php

namespace App\Http\Requests\Admin\Robot;

use App\Http\Requests\Request;

class RobotRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'warehouse_id' => 'numeric|gte:0|nullable',
            'tote_id' => 'numeric|gte:0|nullable',
            'name' => 'alpha_dash|nullable',
        ];
    }
}
