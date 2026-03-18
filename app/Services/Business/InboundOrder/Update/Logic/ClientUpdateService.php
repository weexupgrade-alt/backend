<?php

namespace App\Services\Business\InboundOrder\Update\Logic;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\Update\Validator\ClientUpdateValidate;
use App\Services\Business\ServiceAbstract;
use App\InboundOrderBox;
use Illuminate\Support\Facades\DB;

class ClientUpdateService extends ServiceAbstract
{
    public array $rules = [
        ClientUpdateValidate::class,
    ];

    protected $inboundOrder;

    public function run(): array
    {
        $data = $this->data;
        $this->inboundOrder = InboundOrder::query()->find($data['id']);

        $transformedData = $this->transformData($data);

        InboundOrderBox::validateTooManyBoxes($transformedData['boxes']);

        DB::transaction(function () use ($transformedData) {
            $this->inboundOrder->update($transformedData);
            $this->inboundOrder->items()->chunkById(1000, function ($items) {
                foreach ($items as $item) {
                    $item->delete();
                }
            });
            $this->inboundOrder->boxes()->chunkById(1000, function ($boxes) {
                foreach ($boxes as $box) {
                    $box->delete();
                }
            });

            $itemCount = InboundOrderBox::batchInboundBoxAndItems($this->inboundOrder, $transformedData['boxes']);

            $this->inboundOrder->item_count = $itemCount;
            $this->inboundOrder->save();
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
