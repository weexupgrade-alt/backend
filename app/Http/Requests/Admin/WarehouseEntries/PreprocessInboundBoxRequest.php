<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Helper;
use App\InboundOrder;
use Illuminate\Foundation\Http\FormRequest;

class PreprocessInboundBoxRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'entryId' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    // 查看entryId中是否存在 . 这个字符串
                    if (!str_contains($value, '.')) {
                        return $fail(
                            Helper::trans('warehouse-entries.preprocess-inbound-box.request-entry-type-error')
                        );
                    }
                    // 分割入库单和箱子
                    list($entryId, $boxId) = explode('.', $value);
                    // 查看入库单是否存在
                    $inboundOrder = InboundOrder::query()->where('entryId', $entryId)->first();
                    if (!$inboundOrder) {
                        return $fail(
                            Helper::trans('warehouse-entries.preprocess-inbound-box.request-entry-not-exists')
                        );
                    }
                    // 查看箱子是否存在
                    $box = $inboundOrder->boxes()->with(['items.commodity'])->where('boxId', $boxId)->first();
                    if (!$box) {
                        return $fail(
                            Helper::trans('warehouse-entries.preprocess-inbound-box.request-box-not-exists', [
                                'boxId' => $boxId,
                            ])
                        );
                    }
                    $this->offsetSet('box', $box);
                }
            ]
        ];
    }

    public function messages(): array
    {
        return [
            'entryId.required' => Helper::trans('warehouse-entries.preprocess-inbound-box.request-entry-not-null'),
        ];
    }
}
