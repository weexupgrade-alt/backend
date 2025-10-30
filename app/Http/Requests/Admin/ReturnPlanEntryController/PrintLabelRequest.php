<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class PrintLabelRequest extends FormRequest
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
            'type' => [
                'required',
                'integer',
                'min:1',
                'bail',
            ],
            'retry' => [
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
            'type' => $this->route('type'),
        ]);
    }
}
