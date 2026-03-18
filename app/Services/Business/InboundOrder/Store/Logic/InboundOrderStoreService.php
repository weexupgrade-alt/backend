<?php

namespace App\Services\Business\InboundOrder\Store\Logic;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\Store\Validator\InboundOrderStoreValidate;
use App\Services\Business\ServiceAbstract;
use App\InboundOrderBox;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InboundOrderStoreService extends ServiceAbstract
{
    public string $modelName = \App\InboundOrder::class;
    public array $rules = [
        InboundOrderStoreValidate::class,
    ];

    public function run(): array
    {
        $data = $this->data;

        $transformedData = $this->transformData($data);

        InboundOrderBox::validateTooManyBoxes($transformedData['boxes']);

        DB::transaction(function () use ($transformedData) {
            $transformedData['user_id'] = \auth()->id();
            $warehouseEntry = new $this->modelName($transformedData);
            $warehouseEntry->save();

            $itemCount = InboundOrderBox::batchInboundBoxAndItems($warehouseEntry, $transformedData['boxes']);
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
        });

        return [];
    }

    protected function transformData(array $data): array
    {
        $isOfficial = $data['data']['isOfficialShipper'] ?? false;
        $entryType = $data['data']['entryType'] ?? '';

        if (!InboundOrder::supportEntryType($isOfficial, $entryType)) {
            throw new \App\Exceptions\LogicException(Helper::trans('warehouse-entries.store.unsupported-shipping-type'));
        }

        if ($isOfficial) {
            $hasRequiredFiles = $data['data']['commercialInvoiceUrl'] ??
                                $data['data']['packingListUrl'] ??
                                $data['data']['customsFileUrl'];
            if (!$hasRequiredFiles) {
                throw new \App\Exceptions\LogicException(Helper::trans('warehouse-entries.store.required-files'));
            }
        }

        $trackingNumber = $data['data']['trackingNumber'] ?? '';
        if ($trackingNumber) {
            $trackingNumber = Helper::removeBlank($trackingNumber);
        }

        return [
            'is_official_shipper' => $isOfficial,
            'entry_type' => $entryType,
            'load_type' => $data['data']['loadType'] ?? null,
            'trackingNumber' => $trackingNumber,
            'commercial_invoice_url' => $data['data']['commercialInvoiceUrl'] ?? null,
            'packing_list_url' => $data['data']['packingListUrl'] ?? null,
            'customs_file_url' => $data['data']['customsFileUrl'] ?? null,
            'boxes' => $data['data']['boxes'],
            'remark' => $data['data']['remark'] ?? null,
            'warehouse_id' => $data['data']['warehouseId'],
            'is_transport' => !empty($data['data']['isTransport']),
        ];
    }
}
