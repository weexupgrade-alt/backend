<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;

class RobotsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'warehouse_id' => 'numeric|gte:0',
            'tote_id' => 'numeric|gte:0',
            'name' => 'alpha_dash',
        ];
    }
}
