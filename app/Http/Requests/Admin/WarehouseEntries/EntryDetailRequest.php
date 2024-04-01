<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class EntryDetailRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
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
