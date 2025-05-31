<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\BulkOutboundOrder;
use App\Helper;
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
                        return $fail(Helper::trans('outbound-orders.store-addition-price.order-not-exist'));
                    }
                    $this->offsetSet('order', $order);
                },
            ],
            'charge_name' => [
                'required',
                function ($attribute, $value, $fail) {
                    if (!in_array($value, ChargeManager::supportChargeNames())) {
                        return $fail(Helper::trans('outbound-orders.store-addition-price.unsupported-charge', ['charge' => $value]));
                    }
                },
                'bail',
            ],
            'name' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (in_array($value, ChargeManager::supportChargeNames())) {
                        return $fail(Helper::trans('outbound-orders.store-addition-price.invalid-name'));
                    }
                },
                'bail',
            ],
            'price' => [
                'required',
                function ($attribute, $value, $fail) {
                    if (!is_numeric($value)) {
                        return $fail(Helper::trans('outbound-orders.store-addition-price.invalid-price-numeric', ['price' => $value]));
                    }
                    if ($value < 0) {
                        return $fail(Helper::trans('outbound-orders.store-addition-price.invalid-price-negative'));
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
