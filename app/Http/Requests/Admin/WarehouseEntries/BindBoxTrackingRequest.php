<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\InboundOrderBox;
use App\Rules\SnowflakeId;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class BindBoxTrackingRequest extends FormRequest
{
    public function rules(): array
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
                        return $fail('箱子不存在');
                    }
                    if ($box->state != InboundOrderBox::STATE_RECEIVED) {
                        return $fail('箱子还未进行预处理，不能绑定tracking');
                    }
                    $this->offsetSet('box', $box);
                },
            ],
            'tracking_no' => [
                'required',
                GeneralParameterValidationParams::$validateTrackingNo['rule']['tracking_no'],
            ],
        ];
    }

    public function messages(): array
    {
        return [
            GeneralParameterValidationParams::$validateTrackingNo['message']['tracking_no.regex']
        ];
    }
}
