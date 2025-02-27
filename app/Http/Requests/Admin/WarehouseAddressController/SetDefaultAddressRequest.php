<?php

namespace App\Http\Requests\Admin\WarehouseAddressController;

use App\Exceptions\LogicException;
use App\Rules\SnowflakeId;
use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;

class SetDefaultAddressRequest extends FormRequest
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
                function ($attribute, $value, $fail) {
                    if (Warehouse::isDisable($value)) {
                        throw new LogicException("不能切换到已禁用仓库");
                    }
                }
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
