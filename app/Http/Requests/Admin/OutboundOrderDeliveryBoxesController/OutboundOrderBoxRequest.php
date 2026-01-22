<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

use App\Helper;
use App\OutboundOrderBox;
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
                    if (!$box = OutboundOrderBox::query()->find($value)) {
                        return $fail(Helper::trans('outbound-order-delivery-boxes.box-not-exist'));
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
