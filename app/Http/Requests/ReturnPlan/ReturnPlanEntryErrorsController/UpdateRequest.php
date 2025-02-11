<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntryErrorsController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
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
            'action' => [
                'required',
                'string',
                'in:discard,change-barcode,take-photo',
            ],
            'new_barcode' => [
                'nullable',
                'string',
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
