<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class RevertRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
        ];
        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
