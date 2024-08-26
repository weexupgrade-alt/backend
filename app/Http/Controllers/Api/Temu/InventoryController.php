<?php

namespace App\Http\Controllers\Api\Temu;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\InventoryLog;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\TemuNotify;
use App\Services\Temu\Tools\TemuTools;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

class InventoryController extends TemuController
{
    //100:入库上架
    //110:退货上架
    //120:盘盈
    //130:平台出库
    //140:非平台出库
    //150:盘亏
    //160:退供出库
    //170:正转残
    //180:残转正
    //190:其它库存增加
    //200:其它库存减少
    //201:temu 平台取消库存减增加
    // TODO:: 130  140 160 170 201  需要确认?? 目前已定义的也需要确认?? 小转大 大转小对temu用户来说在temu那边的总数不变??
    // 定义查询的流水操作类型范围，以及映射temu流水和至美通流水类型
    public const OPT_TYPE = [
        InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY => 100,                            //  小包头程上架 +
        inventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY => 100,                       //  大宗头程上架 +
        InventoryLog::CHANGE_METHOD_RETURN_ORDER => 110,                                //  小包退件上架 +
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY => 110,                           //  大宗退仓入库 +
        InventoryLog::CHANGE_METHOD_INVENTORY_CHECK => ['+' => 120, '-' => 150],        //  盘点 + -
        InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER => 130,                              //  小包出库 -
        InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER => 130,                         //  大宗出库 -
//        InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY => ['+' => 190, '-' => 200],      //  小包转大宗 + -
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR => 180,                           //  大宗异常货物入库 +
//        InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY => ['+' => 190, '-' => 200],    //  大宗转小 + -
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE => 190,                          //  退仓计划删除 +
        InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY => 190,                          //  零星上架 +
        InventoryLog::CHANGE_METHOD_RETURN_CLAIM => 190,                                //  小包退件认领 +
        InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD => 200,                           //  一件代发弃置 -
        InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD => 200,                      //  大宗弃置 -
//        InventoryLog::MIGRATION, // 数据库老数据，可考虑去掉
//        InventoryLog::MIGRATE, // 数据库老数据，可考虑去掉
    ];




    /**
     * 3.1 库存查询接口
     * 包含在途库存 按照仓库分组
     * @param Request $request
     * @return array
     */
    public function inventoryList(Request $request): array
    {

        try {
            $userId = auth()->id();
            $cwSkuCodeList = $request->json('cwSkuCodeList');

            // 在库 包含大宗和小包,
            // 以v2_commodities为主表v2_commodity_warehouses为附表。避免使用exists查询
            $inStock = Commodity::whereIn('SKU', $cwSkuCodeList)
                ->withoutGlobalScope(DataTypeScope::class)
                ->where('user_id', $userId)
                ->with([
                    'warehouses' => fn (Relation $query) => $query->select(['data_type', 'commodity_id', 'warehouse_id', 'total_mounted_count', 'sorting_count'])->withoutGlobalScope(DataTypeScope::class) /** @phpstan-ignore-line */
                ])
                ->select(['id', 'SKU'])
                ->get();

            // 所有货物id
            $commodityIds = $inStock->pluck('id')->toArray();

            // 在途商品 全部按照小包处理&&一个在途单只能对应一个仓库&&shipping 状态
            $onOrder = WarehouseEntry::where(['user_id' => $userId, 'state' => WarehouseEntry::STATE_SHIPPING])
                ->withoutGlobalScope(DataTypeScope::class)
                ->with([
                    'items' => fn (Relation $query) => $query->whereIn('commodity_id', $commodityIds)->withoutGlobalScope(DataTypeScope::class)->select(['count', 'box_id', 'commodity_id']) /** @phpstan-ignore-line */
                ])
                ->select(['id', 'trackingNumber', 'warehouse_id'])
                ->get();

            // 去重拿到所有的仓库id
            $warehouseIds = $inStock->pluck('warehouses')->collapse()->pluck('warehouse_id')->unique()->toArray();

            // 仓库信息map后面做映射使用
            $wareHousesMap = Warehouse::whereIn('id', $warehouseIds)
                ->select(['code', 'id', 'country'])
                ->get()
                ->keyBy('id')
                ->toArray();

            // 按照temu格式处理返回数据
            $inventoryInfoMap = $this->getInventoryInfo($inStock, $wareHousesMap, $onOrder);

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'inventoryInfoMap' => $inventoryInfoMap
                ],
                'serverTime' => time()
            ];
        } catch (\Exception $e) {
            TemuNotify::responseError(self::INVENTORY_LIST_ERROR['msg'] . ':' . $e->getMessage());
            return [
                'success' => false,
                'errorCode' => self::INVENTORY_LIST_ERROR['code'],
                'errorMsg' => self::INVENTORY_LIST_ERROR['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }


    /**
     * 3.2 库存流水查询接口
     * @param Request $request
     * @return array
     */
    public function inventoryChangeList(Request $request): array
    {

        try {
            $pageSize = $request->json('pageSize');                 // 每页数量
            $pageNo = $request->json('pageNo');                     // 页码
            $cwWarehouseCode = $request->json('cwWarehouseCode');   // 仓库code
            $cwSkuCode = $request->json('cwSkuCode');               // sku
            $startTime = $request->json('startTime');               // 开始时间
            $endTime = $request->json('endTime');                   // 结束时间
            $userId = auth()->id();

            $warehouseId = Warehouse::where('code', $cwWarehouseCode)->value('id');
            // 一个sku可能对应两个产品 一个大宗和一个小包
            $commodityId = Commodity::where(['SKU' => $cwSkuCode, 'user_id' => $userId])
                ->withoutGlobalScope(DataTypeScope::class)
                ->select(['id', 'SKU', 'data_type'])
                ->get()
                ->pluck('id')                                                  /** @phpstan-ignore-line */
                ->toArray();

            // 确定需要查询字段，从新表 v2_warehouse_inventory_logs 里面查
            $fields = ['id', 'commodity_id', 'meta', 'warehouse_id', 'user_id', 'change_method', 'created_at', 'remark', 'add_quantity', 'deduce_quantity', 'before_quantity', 'after_quantity'];

            $logsData = WarehouseInventoryLog::query()
                ->where(['warehouse_id' => $warehouseId, 'user_id' => $userId])          // 按照仓库和用户过滤
                ->whereIn('commodity_id', $commodityId)
                ->whereIn('change_method', array_keys(self::OPT_TYPE))
                ->whereBetween('created_at', [Carbon::createFromTimestamp($startTime), Carbon::createFromTimestamp($endTime)])
                ->orderBy('id', 'desc')
                ->withoutGlobalScope(DataTypeScope::class)
                ->limit($pageSize)
                ->offset(($pageNo - 1) * $pageSize)
                ->select($fields)
                ->get();


            $inventoryChangeList = $logsData->map(function (WarehouseInventoryLog $item) use ($cwSkuCode, $cwWarehouseCode) {
                $changeQty = $item->add_quantity > 0 ? $item->add_quantity : -$item->deduce_quantity;
                $changeMethod = $item->makeVisible('change_method')->change_method;
                //TODO: 确认库存清点是不是包含 + - 操作 ??
                if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_INVENTORY_CHECK])) {
                    $optType = $changeQty > 0 ? self::OPT_TYPE[$changeMethod]['+'] : self::OPT_TYPE[$changeMethod]['-'];
                } else {
                    // 确定的操作类型直接取映射值
                    $optType = self::OPT_TYPE[$changeMethod];
                }

                // 处理出库单号
                $batchOrderNo = '';
                if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER])) {
                    $orderId = $changeMethod == InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
                        ? OutboundOrder::where('orderId', TemuTools::convertOrderNumber($item->remark))->value('id')
                        : BulkOutboundOrder::where('orderId', TemuTools::convertOrderNumber($item->remark))->value('id');

                    $batchOrderNo = $changeMethod == InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
                        ? TemuQueryBatchOrderList::where('outbound_order_id', $orderId)->first()->batchOrder->value('batch_order_no')
                        : TemuQueryBulkBatchOrderList::where('bulk_outbound_order_id', $orderId)->first()->bulkBatchOrder->value('batch_order_no');

                    $batchOrderNo = empty($batchOrderNo) ? '' : $batchOrderNo;
                }

                return [
                    'uniqueId' => $item->id,                                    // 唯一id取数据表的id
                    'cwSkuCode' => $cwSkuCode,
                    'cwWarehouseCode' => $cwWarehouseCode,
                    'platformOpt' => !empty($batchOrderNo),                     // boolean
                    'optType' => $optType,
                    'refNo' => $batchOrderNo,
                    'startQty' => $item->before_quantity,
                    'endQty' => $item->after_quantity,
                    'changeQty' => $changeQty,
                    'changeTime' => $item->created_at->timestamp,
                    'remark' => $item->remark
                ];
            })->toArray();

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'totalCount' => $logsData->count(),
                    'inventoryChangeList' => $inventoryChangeList
                ],
                'serverTime' => time()
            ];
        } catch (\Exception $e) {
            TemuNotify::responseError(self::INVENTORY_CHANGE_LIST_ERROR['msg'] . ':' . $e->getMessage());
            return [
                'success' => false,
                'errorCode' => self::INVENTORY_CHANGE_LIST_ERROR['code'],
                'errorMsg' => self::INVENTORY_CHANGE_LIST_ERROR['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }


    /**
     * 转换temu需要的数据格式
     * @psalm-suppress InvalidArgument
     * @param Collection $inStock
     * @param array $wareHousesMap
     * @param Collection $onOrder
     * @return array
     */
    private function getInventoryInfo(Collection $inStock, array $wareHousesMap, Collection $onOrder): array
    {
        // 数据流式操作不可以有查库操作，提高代码可读性
        return $inStock
            ->flatMap(function (Commodity $item) use ($wareHousesMap, $onOrder) {
                return $item->warehouses /** @phpstan-ignore-line */
                    ->map(function (CommodityWarehouse $subItem) use ($item, $wareHousesMap, $onOrder) {
                        // 一个用户可能存在多个在途单 -> 同一个库 同一个商品 做累加 计算在途商品
                        $onOrderQty = $onOrder->where('warehouse_id', $subItem->warehouse_id)->pluck('items')->collapse()->where('commodity_id', $subItem->commodity_id)->sum('count');
                        return [
                            'cwSkuCode' => $item->SKU,
                            'cwWarehouseCode' => $wareHousesMap[$subItem->warehouse_id]['code'],  // 仓库名和仓库code 保持一致
                            'cwWarehouseName' => $wareHousesMap[$subItem->warehouse_id]['code'],
                            'cwWarehouseRegionCode' => $wareHousesMap[$subItem->warehouse_id]['country'],
                            'inStockQty' => $subItem->total_mounted_count,
                            'onOrderQty' => $onOrderQty,
                            'usableQty' => $subItem->total_mounted_count - $subItem->sorting_count,  // 可用库存等于 总数 - 锁定
                        ];
                    });
            })
            ->groupBy('cwSkuCode')                                                        //   先按照 sku 做分组  一个sku可能对应大宗和小包两个不同的商品
            ->map(function (Collection $item) {
                return $item
                    ->groupBy('cwWarehouseCode')                                          //   再按照 仓库做分组
                    ->map(function (Collection $item) {
                        return $item->reduce(function ($carry, $item) {
                            //   累加 同一个仓库 && 同一个sku(可能包含大宗小包) 的商品
                            if (!$carry) {
                                return $item;
                            }
                            $carry['inStockQty'] += $item['inStockQty'];
                            $carry['onOrderQty'] += $item['onOrderQty'];
                            $carry['usableQty'] += $item['usableQty'];
                            return $carry;
                        });
                    })
                    ->values();
            })
            ->toArray();
    }
}
