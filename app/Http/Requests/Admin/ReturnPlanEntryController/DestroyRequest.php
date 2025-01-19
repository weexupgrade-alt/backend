<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class DestroyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('return_plan_entry'),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('return_plan_entry'),
        ]);
    }
}
