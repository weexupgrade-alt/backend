<?php

namespace App\Services\Business\ThirdpartyLogicServices\Repository\Business;

use App\Exceptions\LogicException;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use Illuminate\Validation\ValidationException;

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

    public static array $messages = [
        'warehouse_id.required'          => 'Warehouse ID is required',
        'warehouse_id.numeric'           => 'Warehouse ID must be a number',
        'user_id.required'               => 'User ID is required',
        'user_id.numeric'                => 'User ID must be a number',
        'is_official_shipper.required'   => 'Is official shipper is required',
        'is_official_shipper.boolean'    => 'Is official shipper must be true or false',
        'trackingNumber.required'        => 'Tracking number is required',
        'trackingNumber.string'          => 'Tracking number must be a string',
        'commercial_invoice_url.string'  => 'Commercial invoice URL must be a string',
        'entry_type.string'              => 'Entry type must be a string',
        'load_type.string'               => 'Load type must be a string',
        'packing_list_url.string'        => 'Packing list URL must be a string',
        'customs_file_url.string'        => 'Customs file URL must be a string',
        'remark.string'                  => 'Remark must be a string',
        'boxes.required'                 => 'Boxes are required',
        'boxes.array'                    => 'Boxes must be an array',
        'boxes.*.box_id.required'        => 'Box ID is required for each box',
        'boxes.*.box_id.numeric'         => 'Box ID must be a number for each box',
        'boxes.*.items.required'         => 'Items are required for each box',
        'boxes.*.items.array'            => 'Items must be an array for each box',
        'boxes.*.items.*.id.required'    => 'Item ID is required for each item',
        'boxes.*.items.*.id.numeric'     => 'Item ID must be a number for each item',
        'boxes.*.items.*.count.required' => 'Item count is required for each item',
        'boxes.*.items.*.count.min'      => 'Item count must be at least 1 for each item',
    ];

    /**
     * 创建小包头程入库单
     *
     * @throws LogicException
     */
    public static function store($preData): InboundOrder
    {
        try {
            $data = validator($preData, self::$rules, self::$messages)->validate();
        } catch (ValidationException $e) {
            throw new LogicException($e->validator->errors()->first());
        }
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
