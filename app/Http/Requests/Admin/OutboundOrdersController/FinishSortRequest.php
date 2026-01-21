<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class FinishSortRequest extends Request
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                new SnowflakeId('id')
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
