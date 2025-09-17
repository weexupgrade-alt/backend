<?php

namespace App\Services\Business\ThirdpartyLogicServices\Repository\Business;

use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;

class WarehouseEntryService
{
    public static array $rules = [
        'warehouse_id'           => 'required|numeric',
        'user_id'                => 'required|numeric',
        'is_official_shipper'    => 'required|boolean',
        'trackingNumber'         => 'required|string',
        'commercial_invoice_url' => 'nullable|string',
        'entry_type'             => 'nullable|string',
        'load_type'              => 'nullable|string',
        'packing_list_url'       => 'nullable|string',
        'customs_file_url'       => 'nullable|string',
        'remark'                 => 'nullable|string',
        'boxes'                  => 'required|array',
        'boxes.*.box_id'         => 'required|numeric',
        'boxes.*.items'          => 'required|array',
        'boxes.*.items.*.id'     => 'required|numeric',
        'boxes.*.items.*.count'  => 'required|min:1',
    ];

    /**
     * 创建小包头程入库单
     */
    public static function store($preData): InboundOrder
    {
        $data = validator($preData, self::$rules)->validate();

        $warehouseEntry = new InboundOrder($data);
        $warehouseEntry->save();
        // 记录item 总数
        $itemCount = 0;
        foreach ($data['boxes'] as $value) {
            $box = new InboundOrderBox(['boxId' => $value['box_id']]);
            $box->entry_id = $warehouseEntry->id;
            $box->save();

            foreach ($value['items'] as $item) {
                $boxItem = new InboundOrderBoxItem([
                    'commodity_id' => $item['id'],
                    'count'        => $item['count']
                ]);
                $itemCount += $item['count'];
                $box->items()->save($boxItem);
            }

            $warehouseEntry->boxes()->save($box);
        }
        // 保存 item 总数
        $warehouseEntry->item_count = $itemCount;
        $warehouseEntry->save();

        return $warehouseEntry;
    }
}
