<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class WarehouseEntriesController extends TemuController
{
    /**
     * 11.1 备货入库委托单创建接口
     * 头程单
     *
     * @param Request $request
     * @return array
     */
    public function store(Request $request)
    {

        // TODO 保证接口幂等性 需要在外面包的那层处理 @肖铭
        $data = $this->validateRequest($request);

        DB::transaction(function () use ($data) {
            $warehouseEntryModelName = $this->getResourceModelName();

            // 创建 v2_warehouse_entries
            $warehouseEntry = new $warehouseEntryModelName($data);
            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            $itemCount = 0;

            collect($data['boxes'])->each(function ($value) use ($warehouseEntry, $warehouseEntryBoxModelName, $warehouseEntryBoxItemModelName, &$itemCount) {
                // 创建箱子 v2_warehouse_entry_boxes
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['box_id']]);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                // 创建箱子的商品 v2_warehouse_entry_box_items
                collect($value['items'])->each(function ($item) use ($box, $warehouseEntryBoxItemModelName, &$itemCount) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $itemCount += $item['count'];
                    $box->items()->save($boxItem);
                });

                // 关联箱子
                $warehouseEntry->boxes()->save($box);
            });

            // 更新头程商品数量
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
            // 自动确认入库单 draft -> shipping
            $warehouseEntry->runEvent('confirm_shipping');
        });

        return [
            'success' => true,
            'errorCode' => 0,
            'errorMsg' => '',
            'result' => [
                'stockApplySn' => $data['stock_apply_no'],
            ],
            'serverTime' => time()
        ];
    }


    /**
     * 验证请求
     *
     * @param Request $request
     * @return array
     */
    protected function validateRequest(Request $request)
    {
        // TODO: 这个接口里面没有带货主的token信息，需要从货主code里面去取用户信息，在中间件里面做
        // 货主号
        $cwProviderCode = $request->json('cwProviderCode');

        // 用户ID
        $userId = auth()->id() ?? 80000; // 测试需要改

        // 仓库号
        $cwWarehouseCode = $request->json('cwWarehouseCode');

        // 查询仓库信息
        $warehouseId = Warehouse::where(['code' => $cwWarehouseCode, 'active' => true])->first()->id;

        // 备货单号，主键
        $stockApplySn = $request->json('stockApplySn');

        // sku列表 默认只有一个箱子
        $skuList = $request->json('skuList');

        // 转换sku为box数据
        $map = Arr::pluck($skuList, 'qty', 'cwSkuCode');

        // 构建box数据 只找小包产品 datatype 为 commodity
        $commodities = Commodity::whereIn('SKU', Arr::pluck($skuList, 'cwSkuCode'))
            ->get()
            ->map(fn($item) => ['id' => $item->id, 'count' => $map[$item->SKU]])
            ->toArray();

        $boxes = [
            [
                'box_id' => 1,
                'items' => $commodities
            ]
        ];

        return [
            'warehouse_id' => $warehouseId,                     // 指定仓库id 不走model里面的boot里的仓库id
            'user_id' => $userId,
            'is_official_shipper' => false,
            'entry_type' => 'express',                          //  TODO: 默认选择选择什么运输类型 ??
            'trackingNumber' => $stockApplySn,                  //  TODO: 运单号?? 暂时拿备货单号代替
            'commercial_invoice_url' => null,
            'packing_list_url' => null,
            'customs_file_url' => null,
            'boxes' => $boxes,
            'remark' => 'temu' . $stockApplySn,
            'stock_apply_type' => 'temu',                       // 备货类型
            'stock_apply_no' => $stockApplySn,                  // temu stockApplySn 备货单号保存在这里
        ];
    }


    protected function getResourceModelName()
    {
        return WarehouseEntry::class;
    }


    protected function getWarehouseEntryBoxModelName()
    {
        return WarehouseEntryBox::class;
    }


    protected function getWarehouseEntryBoxItemModelName()
    {
        return WarehouseEntryBoxItem::class;
    }
}
