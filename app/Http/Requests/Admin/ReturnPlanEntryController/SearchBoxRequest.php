<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryController;

use App\Helper;
use App\Http\Requests\Request;

class SearchBoxRequest extends Request
{
    public function rules(): array
    {
        return [
            'query1' => 'required|string|min:1',
        ];
    }
}
