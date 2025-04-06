<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\InboundOrderBox;
use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class BindBoxTrackingRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'boxId' => [
                'required',
                'min:1',
                new SnowflakeId('boxId'),
                'bail',
                function ($attribute, $value, $fail) {
                    // 首先拿取到对应的箱子
                    $box = InboundOrderBox::query()->where('id', $value)->first();
                    if (!$box) {
                        return $fail('箱子不存在');
                    }
                    if ($box->state != InboundOrderBox::STATE_RECEIVED) {
                        return $fail('箱子还未进行预处理，不能绑定tracking');
                    }
                    $inbound = $box->entry ?? null;
                    if (!$inbound) {
                        return $fail('箱子没有查找到对应的入库单');
                    }
                    $this->offsetSet('box', $box);
                    $this->offsetSet('inbound', $inbound);
                },
            ],
        ];

        return array_merge($rules, GeneralParameterValidationParams::$validateTrackingNoRequired['rule']);
    }

    public function messages(): array
    {
        return array_merge([], GeneralParameterValidationParams::$validateTrackingNoRequired['message']);
    }
}
