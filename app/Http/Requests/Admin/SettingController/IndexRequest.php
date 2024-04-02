<?php

namespace App\Http\Requests\Admin\SettingController;

use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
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
