<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryErrorsController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('return_plan_entry_error'),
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
