<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntryErrorsController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('error'),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('error'),
        ]);
    }
}
