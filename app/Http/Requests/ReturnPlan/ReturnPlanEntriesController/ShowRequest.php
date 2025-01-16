<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntriesController;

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
