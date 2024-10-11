<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Http\Requests\Temu\InventoryController\InventoryChangeListRequest;
use App\Http\Requests\Temu\InventoryController\InventoryListRequest;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\TemuNotify;
use App\Services\Temu\Logic\InventoryLogic;
use App\Services\Temu\Tools\TemuTools;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\Relation;

class InventoryController extends TemuController
{
    /**
     * 3.1 库存查询接口
     * 包含在途库存 按照仓库分组
     * @param InventoryListRequest $request
     * @return array
     */
    public function inventoryList(InventoryListRequest $request): array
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
                    'warehouses' => fn (Relation $query) => $query->whereIn('warehouse_id', TemuTools::getConfigWarehouseIds())->select(['data_type', 'commodity_id', 'warehouse_id', 'total_mounted_count', 'sorting_count'])->withoutGlobalScope(DataTypeScope::class) /** @phpstan-ignore-line */
                ])
                ->select(['id', 'SKU'])
                ->get();

            // 所有货物id
            $commodityIds = $inStock->pluck('id')->toArray();

            // 在途商品 全部按照小包处理&&一个在途单只能对应一个仓库&&shipping 状态
            $onOrder = WarehouseEntry::where(['user_id' => $userId])
                ->whereIn('state', WarehouseEntry::userShippingState())
                ->whereIn('warehouse_id', TemuTools::getConfigWarehouseIds())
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
            /**@psalm-suppress InvalidArgument */
            $inventoryInfoMap = InventoryLogic::getInventoryInfo($inStock, $wareHousesMap, $onOrder);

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
            TemuNotify::responseError(self::INVENTORY_LIST_ERROR['msg'] . ':' . $e->getMessage(), $e);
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
     * @param InventoryChangeListRequest $request
     * @return array
     */
    public function inventoryChangeList(InventoryChangeListRequest $request): array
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
            if (!in_array($warehouseId, TemuTools::getConfigWarehouseIds())) {
                return [
                    'success' => false,
                    'errorCode' => self::UN_SUPPORT_WAREHOUSES['code'],
                    'errorMsg' => self::UN_SUPPORT_WAREHOUSES['msg'],
                    'result' => [],
                    'serverTime' => time()
                ];
            }

            // 一个sku可能对应两个产品 一个大宗和一个小包
            $commodityId = Commodity::where(['SKU' => $cwSkuCode, 'user_id' => $userId])
                ->withoutGlobalScope(DataTypeScope::class)
                ->select(['id', 'SKU', 'data_type'])
                ->get()
                ->pluck('id')/** @phpstan-ignore-line */
                ->toArray();

            // 查询字段
            $fields = ['id', 'commodity_id', 'meta', 'warehouse_id', 'user_id', 'change_method', 'created_at', 'remark', 'add_quantity', 'deduce_quantity', 'before_quantity', 'after_quantity'];

            $totalCount = WarehouseInventoryLog::query()
                ->where(['warehouse_id' => $warehouseId, 'user_id' => $userId])
                ->whereIn('commodity_id', $commodityId)
                ->whereIn('change_method', array_keys(InventoryLogic::OPT_TYPE))
                ->whereBetween('created_at', [Carbon::createFromTimestamp($startTime), Carbon::createFromTimestamp($endTime)])
                ->withoutGlobalScope(DataTypeScope::class)
                ->count();

            $logsData = WarehouseInventoryLog::query()
                ->where(['warehouse_id' => $warehouseId, 'user_id' => $userId])          // 按照仓库和用户过滤
                ->whereIn('commodity_id', $commodityId)
                ->whereIn('change_method', array_keys(InventoryLogic::OPT_TYPE))
                ->whereBetween('created_at', [Carbon::createFromTimestamp($startTime), Carbon::createFromTimestamp($endTime)])
                ->orderBy('id', 'desc')
                ->withoutGlobalScope(DataTypeScope::class)
                ->limit($pageSize)
                ->offset(($pageNo - 1) * $pageSize)
                ->select($fields)
                ->get()
                ->makeVisible('change_method');


            $inventoryChangeList = $logsData->map(function (WarehouseInventoryLog $item) use ($cwSkuCode, $cwWarehouseCode) {
                $changeQty = $item->add_quantity > 0 ? $item->add_quantity : -$item->deduce_quantity;
                [$batchOrderNo, $optType] = InventoryLogic::getBatchOrderInfo($item, $changeQty);

                return [
                    'uniqueId' => $item->id,                                    // 唯一id取数据表的id
                    'cwSkuCode' => $cwSkuCode,
                    'cwWarehouseCode' => $cwWarehouseCode,
                    'refNo' => $batchOrderNo,
                    'platformOpt' => !empty($batchOrderNo),                     // boolean
                    'optType' => $optType,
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
                    'totalCount' => $totalCount,
                    'inventoryChangeList' => $inventoryChangeList
                ],
                'serverTime' => time()
            ];
        } catch (\Exception $e) {
            TemuNotify::responseError(self::INVENTORY_CHANGE_LIST_ERROR['msg'] . ':' . $e->getMessage(), $e);
            return [
                'success' => false,
                'errorCode' => self::INVENTORY_CHANGE_LIST_ERROR['code'],
                'errorMsg' => self::INVENTORY_CHANGE_LIST_ERROR['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }
}
