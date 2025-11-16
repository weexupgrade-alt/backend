<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\User;
use Illuminate\Foundation\Http\FormRequest;

class GetStoreBoxDataRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'order_id' => [
                'required',
                'bail',
                'integer',
                new SnowflakeId('order_id'),
                function ($attribute, $value, $fail) {
                    /** @var OutboundOrder $order */
                    $order = OutboundOrder::query()->find($value);
                    if (!$order) { /** @phpstan-ignore-line */
                        return $fail(Helper::trans('outbound-order-delivery-boxes.authorize.order-not-exist'));
                    }

                    $this->offsetSet('order', $order);
                }
            ],
        ];
    }
}
