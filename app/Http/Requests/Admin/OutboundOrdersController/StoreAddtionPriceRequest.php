<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\BulkOutboundOrder;
use App\Rules\SnowflakeId;
use App\Services\Business\Charge\Manager\ChargeManager;
use Illuminate\Foundation\Http\FormRequest;

class StoreAddtionPriceRequest extends FormRequest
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
                function ($attribute, $value, $fail) {
                    if (in_array($value, ChargeManager::supportChargeNames())) {
                        return $fail("保留费用名不能作为附加费用名, 请检查并修改");
                    }
                },
                'bail',
            ],
            'price' => [
                'required',
                function ($attribute, $value, $fail) {
                    if (!is_numeric($value)) {
                        return $fail("费用{$value}必须为数字, 请检查");
                    }
                    if ($value < 0) {
                        return $fail("费用不能为负数, 请检查");
                    }
                },
                'bail',
            ],
            'remark' => [
                'nullable',
                'string',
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
