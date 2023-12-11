<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;

class RobotRequest extends FormRequest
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
