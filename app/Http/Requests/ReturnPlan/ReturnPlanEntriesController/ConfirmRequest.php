<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntriesController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
