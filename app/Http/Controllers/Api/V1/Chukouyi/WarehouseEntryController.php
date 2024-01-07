<?php

namespace App\Http\Controllers\Api\V1\Chukouyi;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\V1\ApiController;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WarehouseEntryController extends ApiController
{
    public function __construct()
    {
    }

    public function createOrder(Request $request)
    {
        $res = $request->json();
        if (!$res) {
            throw new LogicException('参数错误');
        }

        $type = 'commodities';
        $directOrderIds = [];
        $i = 1;
        foreach ($res as $item) {
            $boxes = [];
            foreach ($item['Packs'] as $key => $pack) {
                $row = [];
                $row['box_id'] = $i;
                foreach ($pack['Contents'] as $content) {
                    $commodity = Commodity::where('SKU', $content['Sku']['Number'])->first();
                    if ($commodity) {
                        $row['items'][] = ['id' => $commodity->id,
                            'count' => $content['Quantity']];
                    }
                }
                $i++;
                $boxes[] = $row;
            }


            $data = [
                'trackingNumber' => '',
                'delivery' => 1,
                'remark' => '',
                'sender' => '',
                'address' => '',
                'zipCode' => '',
                'contact' => '',
                'boxes' => $boxes,
                'type' => 'commodities',
                'directOrderIds' => $directOrderIds
            ];

            $res = null;
            DB::transaction(function () use ($data, $boxes, $type, $directOrderIds, &$res) {
                $warehouseEntry = new WarehouseEntry($data);
                $warehouseEntry->user_id = Auth::user()->id;
                $warehouseEntry->save();

                if ($type == 'direct_order') {
                    $warehouseEntry->orders()->saveMany(\App\OutboundOrder::whereIn('id', $directOrderIds)->get());
                }

                $itemCount = 0;
                foreach ($boxes as $index => $value) {
                    $boxData = ['boxId' => $value['box_id']];

                    $box = new WarehouseEntryBox($boxData);
                    $box->entry_id = $warehouseEntry->id;
                    $box->save();
                    if (!$value['items']) {
                        throw new LogicException('商品信息错误');
                    }
                    foreach ($value['items'] as $item) {
                        $boxItem = new WarehouseEntryBoxItem(['commodity_id' => $item['id'],
                            'count' => $item['count']]);
                        $itemCount += $item['count'];
                        $box->items()->save($boxItem);
                    }

                    $warehouseEntry->boxes()->save($box);
                }
                $warehouseEntry->item_count = $itemCount;
                $warehouseEntry->save();
                $res[] = ['orderId' => $warehouseEntry->entryId];
            });
        }

        return response()->json($res, 200);
    }
}
