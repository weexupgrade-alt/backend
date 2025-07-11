<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryController;

use App\Helper;
use Illuminate\Foundation\Http\FormRequest;

class SearchBoxRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'query1' => 'required|string|min:1',
        ];
    }
}
