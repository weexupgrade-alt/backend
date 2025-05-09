<?php

namespace App\Http\Requests\Home\WarehouseEntriesController;

use App\Helper;
use App\InboundOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function rules(): array
    {
        return [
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
                    $boxes = collect($value)->filter(function ($box) {
                        if (!isset($box['items']) || count($box['items']) < 1) {
                            return false;
                        }
                        $firstItem = $box['items'][0];
                        return isset($firstItem['id']) && isset($firstItem['count']);
                    });
                    if ($boxes->isEmpty()) {
                        $fail(__("exceptions.box-required"));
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
                $validator->errors()->add('data.entryType', '不支持的发货类型，请核对');
            }

            if ($isOfficial) {
                $hasRequiredFiles = $this->input('data.commercialInvoiceUrl') ||
                                    $this->input('data.packingListUrl') ||
                                    $this->input('data.customsFileUrl');
                if (!$hasRequiredFiles) {
                    $validator->errors()->add('data', 'Commercial Invoice/Packing List/Customs File required.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'data.isOfficialShipper.required' => '是否至美通承运必填，请核对',
            'data.entryType.required' => '发货类型必填',
            'data.trackingNumber.required_if' => '运单号/柜号必填，请核对',
            'data.loadType.required_if' => '发货类型为「整柜」时，装载类型必填',
            'data.loadType.in' => '选定的装载类型是无效的',
            'data.boxes.required' => __("exceptions.box-required"),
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
        ];

        $data['is_transport'] = !!($this->input('data.isTransport', false));

        $this->merge([
            'data' => $data,
        ]);

        return $this->input('data');
    }
}
