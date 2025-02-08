<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\InboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class ChangeStateRequest extends FormRequest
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
                    if (!$inboundOrder = InboundOrder::query()->find($value)) {
                        return $fail('头程单不存在或已删除，不能执行该操作');
                    }
                    $this->offsetSet('inboundOrder', $inboundOrder);
                },
            ],
            'event' => 'string',
            'questionRemark' => 'string',
            'trackingNumber' => 'string',
            'commercialInvoiceUrl' => 'string',
            'packingListUrl' => 'string',
            'customsFileUrl' => 'string',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
