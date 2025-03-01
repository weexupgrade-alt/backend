<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class RevertRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
        ];
        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
