<?php

namespace App\Http\Requests\Admin\SettingController;

use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        return [
            'key' => [
                'required',
                'string',
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'key' => $this->route('key'),
        ]);
    }
}
