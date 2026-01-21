<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class RemarkSaveRequest extends Request
{
    public function rules(): array
    {
        return [
            'id'   => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'remark' => [
                'nullable',
                'string',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
