<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\logic;

use App\Commodity;
use App\InventoryLog;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;

class SfInventoryLogic
{
    protected const GOODS_STATUS_NORMAL = 'Producto de calidad';// 货品状态常量 todo 文档中都是填的「Producto de calidad」

    // 顺丰要求入库单和出库单引发的库存变更不推送
    public const OPT_TYPE = [
        InventoryLog::CHANGE_METHOD_RETURN_ORDER,                                   // 小包退件上架 +
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY,                              // 大宗退仓入库 +
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR,                              // 大宗异常货物入库 +
        InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,                             // 零星上架 + -
        InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD,                              // 一件代发弃置 -
        InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,                         // 大宗弃置 -
        InventoryLog::CHANGE_EMPTY_COMMODITY_STORAGE,                               //  清空用户所有产品库存 -
        INventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,                      //  异常货物认领 +
        // InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,                            // 小包头程上架 +
        // InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,                       // 大宗头程上架 +
        // InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,                              // 小包出库 -
        // InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,                         // 大宗出库 -
        // InventoryLog::CHANGE_METHOD_RETURN_CLAIM,                                // 小包退件认领 +（数据库里没有）
        // InventoryLog::CHANGE_METHOD_INVENTORY_CHECK,                             // 盘点 + -（数据库里没有）
        // InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE ,                         // 退仓计划删除 -（特殊情况直接删除储位/箱子）
        // InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,                         // 大宗转小 + -（总数不变）
        // InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,                           // 小包转大宗 + -（总数不变）
        // InventoryLog::MIGRATION,                                                 // 数据库老数据，可考虑去掉
        // InventoryLog::MIGRATE,                                                   // 数据库老数据，可考虑去掉
    ];

    /**
     * @desc 获取出库单的 erpOrderNo 和 wmsOrderNo
     *
     * @param  WarehouseInventoryLog  $warehouseInventoryLog
     *
     * @return array [erpOrderNo, wmsOrderNo]
     */
    public static function getSfOrderInfo(WarehouseInventoryLog $warehouseInventoryLog): array
    {
        $changeMethod = $warehouseInventoryLog->change_method;
        $erpOrderNo = '';
        $wmsOrderNo = '';

        // 出库单会有 erpOrderNo 和 wmsOrderNo
        if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER])) {
            $sfCustomerLabelOrder = SfCustomerLabelOrder::query()->where('outbound_order_id', $warehouseInventoryLog->order_id)->first();
            $erpOrderNo = $sfCustomerLabelOrder ? $sfCustomerLabelOrder->erp_order : '';
            $wmsOrderNo = $sfCustomerLabelOrder ? $warehouseInventoryLog->order_no : '';
        }

        return [$erpOrderNo, $wmsOrderNo];
    }

    /**
     * @desc 处理批次库存查询
     *
     * @param  array  $sfCommodityData  // SF 商品数据
     * @param  int    $warehouseId      // 仓库ID
     * @param  array  $params           // 查询参数
     */
    public static function processBatchInventory(array $sfCommodityData, int $warehouseId, array $params): array
    {
        $batchQuery = WarehouseStorageBoxCommodity::query()
            ->whereIn('commodity_id', $sfCommodityData['commodityIds'])
            ->where('warehouse_id', $warehouseId);

        // invRecDate 可能为 null，或者为数组/逗号分隔的日期范围，只有在有效的时候才加 whereBetween
        $invRecDate = $params['param']['invRecDate'] ?? null;
        if (!is_null($invRecDate)) {
            $date = Carbon::createFromFormat('Ymd', $invRecDate);
            $batchQuery->whereBetween('put_on_at', [$date->startOfDay()->toDateTimeString(), $date->endOfDay()->toDateTimeString()]);
        }
        $batchItems = $batchQuery
            ->with('commodity:id,weight,length,width,height,declareValue')
            ->orderBy('mounted_count', 'desc')
            ->orderBy('put_on_at', 'asc')
            ->paginate($params['pageSize'], ['*'], 'page', $params['currentPage']);

        $pageList = null;

        // 统计批次的锁定库存数量
        $lockCommodityBackLogs = WarehouseStorageCommodityBacklog::query()
            ->selectRaw("sum(count) as lock_count,batch_id,commodity_id")
            ->where('warehouse_id', $warehouseId)
            ->whereIn('commodity_id', $sfCommodityData['commodityIds'])
            ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT)
            ->groupBy('batch_id', 'commodity_id')
            ->get()
            ->keyBy('batch_id');

        foreach ($batchItems->items() as $item) {
            if (!isset($sfCommodityData['commodityMap'][$item->commodity_id])) {
                continue;
            }
            $sfCommodity = $sfCommodityData['commodityMap'][$item->commodity_id];
            $pageList[] = self::buildBatchInventoryItem($sfCommodity, $item, $lockCommodityBackLogs, $params);
        }
        return self::buildPaginationResponse($batchItems, $pageList);
    }

    /**
     * @desc 构建批次库存项目数据 - 批次查询 - searchType = 2
     *
     * @param  array  $sfCommodity            SF-商品数据
     * @param         $batchItem
     * @param         $lockCommodityBackLogs  // 批次-锁定库存
     * @param         $params                 // 请求参数
     *
     * @return array
     */
    private static function buildBatchInventoryItem(array $sfCommodity, $batchItem, $lockCommodityBackLogs, $params): array
    {
        $commodity = $batchItem->commodity;
        // 批次-锁定库存
        $lockCommodityBackLog = $lockCommodityBackLogs->get($batchItem->id)->lock_count ?? 0;
        return [
            'companyCode'        => $sfCommodity['company_code'],
            'warehouseCode'      => $params['param']['warehouseCode'],
            'itemCode'           => $sfCommodity['sku_no'],
            'itemName'           => $sfCommodity['item_name'],
            'totalQty'           => $batchItem->mounted_count ?? 0,
            'availableQty'       => ($batchItem->mounted_count ?? 0) - $lockCommodityBackLog,
            'holdQty'            => $lockCommodityBackLog,
            'lotSeq'             => null,
            'grossWeight'        => $commodity ? SfTools::transferWeight($commodity->weight) : 0,
            'netWeight'          => $commodity ? SfTools::transferWeight($commodity->weight) : 0,
            // todo 暂定 长*宽*高
            'volume'             => $commodity ? (float)number_format(((float)$commodity->length * (float)$commodity->width * (float)$commodity->height), 3, '.', '') : 0.0,
            'price'              => $commodity->declareValue ?? 0.00,// 申报价值
            'qualifyHoldQty'     => 0,//正品冻结数量 暂时为0
            'disqualifyHoldQty'  => 0,//残品冻结数量 暂时为0
            'qualifyTotalQty'    => $batchItem->mounted_count,// 批次总数
            'disqualifyTotalQty' => 0,
            'lotAttrVO'          => [
                'goodsStatus' => self::GOODS_STATUS_NORMAL,
                'batchNum'    => $batchItem->storage_batch_id,//  todo 暂定储位批次号
                'mfgDate'     => null,
                'expDate'     => null,
                'recDate'     => $batchItem->put_on_at ? Carbon::parse($batchItem->put_on_at)->format('Y-m-d') : null,// 批次上架时间
                'lotAttr01'   => null,// todo 文档说必填，但是也没说要填什么
            ]
        ];
    }

    /**
     * 构建分页响应结构 - 库存分页查询结构
     */
    public static function buildPaginationResponse($paginatedData, $pageList): array
    {
        return [
            'total'       => $paginatedData->total(),
            'pageSize'    => $paginatedData->perPage(),
            'currentPage' => $paginatedData->currentPage(),
            'totalPage'   => $paginatedData->lastPage(),
            'pageList'    => $pageList
        ];
    }

    /**
     * @desc 构建没查到数据，异常返回结构
     */
    public static function buildNoDataExceptionResponse($requestParams): array
    {
        return [
            'total'       => 0,
            'pageSize'    => $requestParams['pageSize'] ?? 50,
            'currentPage' => 1,
            'totalPage'   => 1,
            'pageList'    => null
        ];
    }

    /**
     * @desc 处理SKU聚合查询
     *
     * @param         $sfCommodityData  // SF 商品数据
     * @param  int    $warehouseId      // 仓库ID
     * @param  array  $params           // 参数
     *
     * @return array
     */
    public static function processSkuInventory($sfCommodityData, int $warehouseId, array $params): array
    {
        $commodities = Commodity::query()
            ->whereIn('id', $sfCommodityData['commodityIds'])
            ->with([
                'warehouses' => fn($query) => $query
                    ->where('warehouse_id', $warehouseId)
                    ->select(['commodity_id', 'warehouse_id', 'total_mounted_count', 'sorting_count'])
            ])
            ->select(['id', 'SKU', 'weight', 'length', 'width', 'height', 'declareValue'])
            ->paginate($params['pageSize'], ['*'], 'page', $params['currentPage']);

        $pageList = null;
        foreach ($commodities->items() as $commodity) {
            if (!isset($sfCommodityData['commodityMap'][$commodity->id])) {
                continue;
            }

            $warehouseStock = $commodity->warehouses->first();
            if (!$warehouseStock) {
                continue;
            }

            $sfCommodity = $sfCommodityData['commodityMap'][$commodity->id];
            $pageList[] = self::buildSkuInventoryItem($sfCommodity, $commodity, $warehouseStock, $params);
        }

        return self::buildPaginationResponse($commodities, $pageList);
    }

    /**
     * @desc 构建SKU库存项目数据 - SKU 聚合查询 - searchType = 1
     *
     * @param $sfCommodityData  //SF-商品数据
     * @param $commodity        //至美通商品数据
     * @param $warehouseStock   //库存数据
     * @param $params           //请求参数
     */
    private static function buildSkuInventoryItem(array $sfCommodityData, $commodity, $warehouseStock, $params): array
    {
        return [
            'companyCode'        => $sfCommodityData['company_code'],
            'warehouseCode'      => $params['param']['warehouseCode'],
            'itemCode'           => $sfCommodityData['sku_no'],
            'itemName'           => $sfCommodityData['item_name'],
            'totalQty'           => $warehouseStock->total_mounted_count ?? 0,
            'availableQty'       => (($warehouseStock->total_mounted_count ?? 0) - ($warehouseStock->sorting_count ?? 0)),
            'holdQty'            => $warehouseStock->sorting_count,
            'lotSeq'             => null,
            'grossWeight'        => SfTools::transferWeight($commodity->weight),
            'netWeight'          => SfTools::transferWeight($commodity->weight),
            'volume'             => (float)number_format(((float)$commodity->length * (float)$commodity->width * (float)$commodity->height), 3, '.', ''),// todo 暂定 长*宽*高
            'price'              => $commodity->declareValue ?? 0.00,// 申报价值
            'qualifyHoldQty'     => 0,//正品冻结数量 暂时为0
            'disqualifyHoldQty'  => 0,//残品冻结数量 暂时为0
            'qualifyTotalQty'    => $warehouseStock->total_mounted_count,// 批次总数
            'disqualifyTotalQty' => 0,
            'lotAttrVO'          => [
                'goodsStatus' => self::GOODS_STATUS_NORMAL,
            ]
        ];
    }

    /**
     * @desc 获取顺丰需要的批次上架时间 - recDate
     *
     * @param  WarehouseInventoryLog  $data
     *
     * @return string
     */
    public static function getRecDate(WarehouseInventoryLog $data): string
    {
        $containerId = $data->container_id;

        if (!$containerId) {
            return now()->format('Y-m-d');
        }

        $takeBatchTime = WarehouseStorage::where('id', $containerId)->value('take_batch_time');
        return $takeBatchTime ? Carbon::parse($takeBatchTime)->format('Y-m-d') : now()->format('Y-m-d');
    }
}
