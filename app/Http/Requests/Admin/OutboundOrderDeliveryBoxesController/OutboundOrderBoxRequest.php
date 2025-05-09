<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

use App\OutboundOrderDeliveryBox;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class OutboundOrderBoxRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    if (!$box = OutboundOrderDeliveryBox::query()->find($value)) {
                        return $fail('box 不存在，请核对');
                    }

                    $this->offsetSet('box', $box);
                },
            ]
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
