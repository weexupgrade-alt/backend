<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class CancelRequest extends Request
{
    public function rules()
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

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
