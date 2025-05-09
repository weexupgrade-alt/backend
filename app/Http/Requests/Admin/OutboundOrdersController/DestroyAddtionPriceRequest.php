<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\BulkOutboundOrder;
use App\Rules\SnowflakeId;
use App\Services\Business\Charge\Manager\ChargeManager;
use Illuminate\Foundation\Http\FormRequest;

class DestroyAddtionPriceRequest extends FormRequest
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    $order = BulkOutboundOrder::query()->find($value);
                    if (empty($order)) {
                        return $fail("订单不存在");
                    }
                    $this->offsetSet('order', $order);
                },
            ],
            'charge_name' => [
                'required',
                function ($attribute, $value, $fail) {
                    if (!in_array($value, ChargeManager::supportChargeNames())) {
                        return $fail("不支持的保留费用{$value}, 请检查");
                    }
                },
                'bail',
            ],
            'name' => [
                'required',
                'string',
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
