<?php

namespace App\Http\Requests\Admin\Robots;

use Illuminate\Foundation\Http\FormRequest;

class RobotTotesRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'warehouse_id' => 'numeric|gt:0',
            'type_id' => 'numeric|gt:0',
            'tote_sn' => 'alpha_num',
            'active' => 'boolean',
        ];
    }
}
