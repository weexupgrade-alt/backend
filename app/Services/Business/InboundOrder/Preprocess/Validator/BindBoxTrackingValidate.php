<?php

namespace App\Services\Business\InboundOrder\Preprocess\Validator;

use App\Helper;
use App\InboundOrderBox;
use App\Rules\SnowflakeId;

class BindBoxTrackingValidate
{
    public static function rules(): array
    {
        return [
            'boxId' => [
                'required',
                'min:1',
                new SnowflakeId('boxId'),
                'bail',
                function ($attribute, $value, $fail) {
                    // 首先拿取到对应的箱子
                    $box = InboundOrderBox::query()->where('id', $value)->first();
                    if (!$box) {
                        return $fail(Helper::trans('warehouse-entries.bind-box-tracking.request-box-not-exists'));
                    }
                    if ($box->state != InboundOrderBox::STATE_RECEIVED) {
                        return $fail(Helper::trans('warehouse-entries.bind-box-tracking.request-box-not-review'));
                    }
                    $inbound = $box->entry ?? null;
                    if (!$inbound) {
                        return $fail(Helper::trans('warehouse-entries.bind-box-tracking.request-box-not-entry'));
                    }
                },
            ],
            'tracking_no' => 'required|max:255'
        ];
    }

    public static function messages(): array
    {
        return [];
    }
}
