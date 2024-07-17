<?php

namespace App\Http\Requests\Traits\ImportTasksController;

use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'uuid',
            ],
        ];
    }

    public function messages()
    {
        return [
            'uuid' => 'import_task 参数不合法',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('import_task'),
        ]);
    }
}
