<?php

namespace App\Services\Business\InboundOrder\Update\Validator;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Validation\Rule;

class ClientUpdateValidate
{
    public static function rules($data): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    /** @var InboundOrder $inboundOrder */
                    $inboundOrder = InboundOrder::query()->find($value);
                    /** @phpstan-ignore-next-line */
                    if (!$inboundOrder) {
                        return $fail(Helper::trans('warehouse-entries.update.not-exist'));
                    }

                    if ($inboundOrder->state != InboundOrder::STATE_DRAFT) {
                        return $fail(Helper::trans('warehouse-entries.update.not-draft'));
                    }
                },
            ],
            'data.warehouseId' => [
                'required',
                'numeric',
            ],
            'data.isOfficialShipper' => 'required|boolean',
            'data.entryType' => 'required|string',
            'data.trackingNumber' => [
                'nullable',
                'string',
                'required_if:data.isOfficialShipper,false',
            ],
            'data.commercialInvoiceUrl' => 'nullable|string',
            'data.packingListUrl' => 'nullable|string',
            'data.customsFileUrl' => 'nullable|string',
            'data.boxes' => [
                'required',
                'array',
                function ($attribute, $value, $fail) {
                    if (!is_array($value) || empty($value)) {
                        $fail(Helper::trans("exceptions.box-required"));
                        return;
                    }

                    foreach ($value as $index => $box) {
                        if (
                            !is_array($box) ||
                            !array_key_exists('items', $box) ||
                            !is_array($box['items']) ||
                            count($box['items']) < 1 ||
                            !array_key_exists('count', $box) ||
                            $box['count'] < 1
                        ) {
                            $fail(Helper::trans("exceptions.box-is-incomplete", ['index' => (int)$index + 1]));
                            return;
                        }

                        foreach ($box['items'] as $item) {
                            if (
                                !is_array($item) ||
                                !array_key_exists('id', $item) ||
                                !array_key_exists('count', $item) ||
                                $item['count'] < 1
                            ) {
                                $fail(Helper::trans("exceptions.box-is-incomplete", ['index' => (int)$index + 1]));
                                return;
                            }
                        }
                    }
                },
            ],
            'data.remark' => 'nullable|string',
            'data.isTransport' => 'nullable|boolean',
            'data.loadType' => [
                'nullable',
                'string',
                'required_if:data.entryType,full',
                Rule::in([
                    InboundOrder::LOAD_TYPE_FLOOR,
                    InboundOrder::LOAD_TYPE_PALLET
                ]),
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'data.warehouseId.required' => Helper::trans('warehouse-entries.store.warehouse-id-required'),
            'data.warehouseId.in' => Helper::trans('warehouse-entries.store.invalid-warehouse-id'),
            'data.isOfficialShipper.required' => Helper::trans('warehouse-entries.store.official-shipper-required'),
            'data.entryType.required' => Helper::trans('warehouse-entries.store.entry-type-required'),
            'data.trackingNumber.required_if' => Helper::trans('warehouse-entries.store.tracking-number-required'),
            'data.loadType.required_if' => Helper::trans('warehouse-entries.store.load-type-required'),
            'data.loadType.in' => Helper::trans('warehouse-entries.store.invalid-load-type'),
            'data.boxes.required' => Helper::trans("exceptions.box-required"),
        ];
    }
}
