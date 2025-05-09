<?php

namespace App\Http\Requests\Admin\CommodityDiscardController;

use App\Http\Requests\Request;
use App\Rules\SnowflakeId;
use Illuminate\Validation\Rule;

class FinishRequest extends Request
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                'bail'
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
