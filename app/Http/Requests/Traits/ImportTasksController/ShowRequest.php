<?php

namespace App\Http\Requests\Traits\ImportTasksController;

use App\Helper;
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
            'uuid' => Helper::trans('import-tasks.show.invalid-parameter'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('import_task'),
        ]);
    }
}
