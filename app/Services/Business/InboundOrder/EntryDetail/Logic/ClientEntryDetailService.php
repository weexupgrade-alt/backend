<?php

namespace App\Services\Business\InboundOrder\EntryDetail\Logic;

use App\InboundOrder;
use App\Services\Business\InboundOrder\EntryDetail\Validator\ClientEntryDetailValidate;
use App\Services\Business\ServiceAbstract;
use App\WarehouseStorageBoxCommodity;

class ClientEntryDetailService extends ServiceAbstract
{
    public array $rules = [
        ClientEntryDetailValidate::class,
    ];

    public function run(): array
    {
        /** @var InboundOrder $inboundOrder */
        $inboundOrder = InboundOrder::query()->find($this->data['id']);
        $data = [];

        if (isset($inboundOrder->items)) {
            $items = $inboundOrder->items;

            foreach ($items as $item) {
                if (isset($data[$item->barCode])) {
                    $data[$item->barCode]['count'] = $data[$item->barCode]['count'] + $item->count;
                    $data[$item->barCode]['mounted_count'] = $data[$item->barCode]['mounted_count'] + $item->mounted_count;
                    $data[$item->barCode]['real_count'] = $data[$item->barCode]['real_count'] + $item->real_count;
                    $data[$item->barCode]['unqualified_count'] = $data[$item->barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['barCode'] = $item->barCode;
                    $row['SKU'] = $item->SKU;
                    $row['declareChineseName'] = $item->declareChineseName;
                    $row['declareEnglishName'] = $item->declareEnglishName;
                    $row['count'] = $item->count;
                    $row['mounted_count'] = $item->mounted_count;
                    $row['real_count'] = $item->real_count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $row['put_on_at'] = '';

                    $info = WarehouseStorageBoxCommodity::where("warehouse_id", $inboundOrder->warehouse_id)
                        ->where("user_id", $inboundOrder->user->id)
                        ->where("commodity_id", $item->commodity_id)->first();

                    if ($info) {
                        $row['put_on_at'] = $info->put_on_at;
                    }

                    $data[$item->barCode] = $row;
                }
            }
        }

        return $data;
    }
}
