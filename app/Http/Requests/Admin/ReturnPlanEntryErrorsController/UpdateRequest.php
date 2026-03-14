<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryErrorsController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class UpdateRequest extends Request
{
    public function rules(): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'photos' => [
                'required',
                'array',
                'bail',
            ],
            'photos.*' => [
                'required',
                'string',
                'bail',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('return_plan_entry_error'),
        ]);
    }
}
