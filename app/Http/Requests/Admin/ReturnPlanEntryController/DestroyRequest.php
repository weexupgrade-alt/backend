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
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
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
