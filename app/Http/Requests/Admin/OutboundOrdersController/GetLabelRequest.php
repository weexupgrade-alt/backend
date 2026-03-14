<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class GetLabelRequest extends Request
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                new SnowflakeId('id'),
                'bail',
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
