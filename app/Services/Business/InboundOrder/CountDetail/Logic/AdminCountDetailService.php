<?php

namespace App\Services\Business\InboundOrder\CountDetail\Logic;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\CountDetail\Validator\AdminCountDetailValidate;
use App\Services\Business\ServiceAbstract;
use App\WarehouseStorageBoxCommodity;

class AdminCountDetailService extends ServiceAbstract
{
    public array $rules = [
        AdminCountDetailValidate::class,
    ];

    public function run(): array
    {
        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrder::query()->find($this->data['id']);
        /** @phpstan-ignore-next-line */
        if (!$inboundOrder) {
            return [
                'success' => false,
                'message' => Helper::trans('admin-warehouse-entries.count-detail.not-found'),
                'code' => 400,
            ];
        }

        if ($inboundOrder->is_transport) {
            return $this->handleTransport($inboundOrder);
        }

        return $this->handleNonTransport($inboundOrder);
    }

    protected function handleTransport(InboundOrder $inboundOrder)
    {
        /** @phpstan-ignore-next-line */
        $items = $inboundOrder->items()
            ->with('commodity')
            ->with('box.entry')
            ->whereHas('box', function ($query) {
                return $query;
            })
            ->whereHas('commodity', function ($query) {
                return $query;
            })
            ->orderBy('id')
            ->get();

        return [
            'success' => true,
            'data' => $items,
        ];
    }

    protected function handleNonTransport(InboundOrder $inboundOrder)
    {
        $data = [];

        if (isset($inboundOrder->items)) {
            $items = $inboundOrder->items;

            foreach ($items as $item) {
                if (isset($data[$item->barCode])) {
                    $data[$item->barCode]['count'] = $data[$item->barCode]['count'] + $item->count;
                    $data[$item->barCode]['mounted_count'] =
                        $data[$item->barCode]['mounted_count'] + $item->mounted_count;
                    $data[$item->barCode]['real_count'] = $data[$item->barCode]['real_count'] + $item->real_count;
                    $data[$item->barCode]['unqualified_count'] =
                        $data[$item->barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['count'] = $item->count;
                    $row['mounted_count'] = $item->mounted_count;
                    $row['real_count'] = $item->real_count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $row['put_on_at'] = '';
                    $row['commodity'] = [
                        'barCode' => $item->barCode,
                        'sku' => $item->sku,
                        'declareChineseName' => $item->declareChineseName,
                        'declareEnglishName' => $item->declareEnglishName,
                    ];

                    $info = WarehouseStorageBoxCommodity::query()
                        ->where("warehouse_id", $inboundOrder->warehouse_id ?? 0)
                        ->where("user_id", $inboundOrder->user_id ?? 0)
                        ->where("commodity_id", $item->commodity_id)
                        ->first();

                    if ($info) {
                        $row['put_on_at'] = $info->put_on_at;
                    }

                    $data[$item->barCode] = $row;
                }
            }
        }

        return [
            'success' => true,
            'data' => array_values($data),
        ];
    }
}
