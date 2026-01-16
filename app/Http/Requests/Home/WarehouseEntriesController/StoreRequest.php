<?php

namespace App\Http\Requests\Home\WarehouseEntriesController;

use App\Helper;
use App\InboundOrder;
use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'data.warehouseId' => [
                'required',
                'numeric',
                Rule::in(Warehouse::canInboundWarehouseList()),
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

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $isOfficial = $this->input('data.isOfficialShipper');
            $entryType = $this->input('data.entryType');

            if (!InboundOrder::supportEntryType($isOfficial, $entryType)) {
                $validator->errors()->add('data.entryType', Helper::trans('warehouse-entries.store.unsupported-shipping-type'));
            }

            if ($isOfficial) {
                $hasRequiredFiles = $this->input('data.commercialInvoiceUrl') ||
                                    $this->input('data.packingListUrl') ||
                                    $this->input('data.customsFileUrl');
                if (!$hasRequiredFiles) {
                    $validator->errors()->add('data', Helper::trans('warehouse-entries.store.required-files'));
                }
            }
        });
    }

    public function messages(): array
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

    public function validated($key = null, $default = null): array
    {
        $validatedData = parent::validated();

        // 处理 `trackingNumber` 去空格逻辑
        if (isset($validatedData['data']['trackingNumber'])) {
            $validatedData['data']['trackingNumber'] = Helper::removeBlank($validatedData['data']['trackingNumber']);
        }

        $data = [
            'is_official_shipper' => $this->input('data.isOfficialShipper'),
            'entry_type' => $this->input('data.entryType'),
            'load_type' => $this->input('data.loadType'),
            'trackingNumber' => $validatedData['data']['trackingNumber'] ?? '',
            'commercial_invoice_url' => $this->input('data.commercialInvoiceUrl'),
            'packing_list_url' => $this->input('data.packingListUrl'),
            'customs_file_url' => $this->input('data.customsFileUrl'),
            'boxes' => $this->input('data.boxes'),
            'remark' => $this->input('data.remark'),
            'warehouse_id' => $this->input('data.warehouseId'),
        ];

        $data['is_transport'] = !!($this->input('data.isTransport', false));

        $this->merge([
            'data' => $data,
        ]);

        return $this->input('data');
    }
}
