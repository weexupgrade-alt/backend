<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\logic;

use App\Commodity;
use App\InventoryLog;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\WarehouseInventoryLog;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Database\Eloquent\Relations\Relation;

class SfInventoryLogic
{
    protected const GOODS_STATUS_NORMAL = 'Producto de calidad';// 货品状态常量 todo 文档中都是填的「Producto de calidad」
    // + 操作
    // 100: 入库上架
    // 110: 退货上架
    // 120: 盘盈
    // 180: 残转正
    // 190: 其它库存增加
    // 201: temu 平台取消库存减增加

    // - 操作
    // 130: 平台出库
    // 140: 非平台出库
    // 150: 盘亏
    // 160: 退供出库
    // 170: 正转残
    // 200: 其它库存减少

    // TODO 这里的变动类型待定需要和顺丰确认
    public const OPT_TYPE = [
        InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY       => 100,                       // 小包头程上架 +
        InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY  => 100,                       // 大宗头程上架 +
        InventoryLog::CHANGE_METHOD_RETURN_ORDER           => 110,                       // 小包退件上架 +
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY      => 110,                       // 大宗退仓入库 +
        InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER         => 130,                       // 小包出库 - 140 根据temu的订单号判读是130还是140
        InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER    => 130,                       // 大宗出库 - 140 根据temu的订单号判读是130还是140
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR      => 190,                       // 大宗异常货物入库 +190
        InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY     => ['+' => 190, '-' => 200],  // 零星上架 + -
        InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD      => 200,                       // 一件代发弃置 -
        InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD => 200,                       // 大宗弃置 -
        // InventoryLog::CHANGE_METHOD_RETURN_CLAIM         => 190,                      // 小包退件认领 +（数据库里没有）
        // InventoryLog::CHANGE_METHOD_INVENTORY_CHECK      => ['+' => 120, '-' => 150], // 盘点 + -（数据库里没有）
        // InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE   => 200,                      // 退仓计划删除 -（特殊情况直接删除储位/箱子）
        // InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY  => ['+' => 190, '-' => 200], // 大宗转小 + -（temu总数不变）
        // InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY    => ['+' => 190, '-' => 200], // 小包转大宗 + -（temu总数不变）
        // InventoryLog::MIGRATION, // 数据库老数据，可考虑去掉
        // InventoryLog::MIGRATE,   // 数据库老数据，可考虑去掉
    ];


    /**
     * @desc 获取批次号和操作类型
     *
     * @param  WarehouseInventoryLog  $warehouseInventoryLog
     * @param  int                    $changeQty
     *
     * @return array
     */
    public static function getBatchOrderInfo(WarehouseInventoryLog $warehouseInventoryLog, int $changeQty): array
    {
        $changeMethod = $warehouseInventoryLog->change_method;
        // 处理出库单号
        $batchOrderNo = '';
        // if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER])) {
        //     $orderId = OutboundOrder::where('orderId', TemuTools::convertOrderNumber($warehouseInventoryLog->remark))->value('id');
        //     // TODO 这里找第一条后面的退单会不会对这里有影响需要确认下
        //     $batchOrderNo = $changeMethod == InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
        //         ? TemuQueryBatchOrderList::where('outbound_order_id', $orderId)->first()?->batch_order_no
        //         : TemuQueryCustomerLabelBatchOrderList::where('bulk_outbound_order_id', $orderId)->first()?->batch_order_no;
        //     $batchOrderNo = empty($batchOrderNo) ? '' : $batchOrderNo;
        // }

        if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER])) {
            $outboundOrder = OutboundOrder::query()->where('orderId', TemuTools::convertOrderNumber($warehouseInventoryLog->remark))->first();
            $sfCustomerLabelOrder = SfCustomerLabelOrder::query()->where('outbound_order_id', $outboundOrder->id)->first();
            $erpOrderNo = $sfCustomerLabelOrder ? $sfCustomerLabelOrder->erp_order : '';
            $wmsOrderNo = $outboundOrder ? $outboundOrder->orderId : '';
        }
        // 零星上架 零星下架 有加减操作
        if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY])) {
            $optType = $changeQty > 0 ? self::OPT_TYPE[$changeMethod]['+'] : self::OPT_TYPE[$changeMethod]['-'];
        } elseif (
            in_array(
                $changeMethod,
                [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER]
            )
        ) {
            $optType = $batchOrderNo ? 130 : 140;
        } else {
            // 确定的操作类型直接取映射值
            $optType = self::OPT_TYPE[$changeMethod];
        }
        return [$batchOrderNo, $optType];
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
            if (is_array($invRecDate) && count($invRecDate) === 2) {
                $batchQuery->whereBetween('put_on_at', $invRecDate);
            } elseif (is_string($invRecDate) && str_contains($invRecDate, ',')) {
                [$start, $end] = array_map('trim', explode(',', $invRecDate));
                $batchQuery->whereBetween('put_on_at', [$start, $end]);
            }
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

        //        //同区域转移锁定数量 todo：待确定同区域转移锁定数量是否计入锁定，因为同区域转移锁定数量关联不到批次，等后续确定一下
        //        $lockTasks = WarehouseStorageTask::query()
        //            ->selectRaw("sum(count) as lock_count,commodity_id")
        //            ->where('warehouse_id', $warehouseId)
        //            ->whereIn('commodity_id', $sfCommodityData['commodityIds'])
        //            ->where('source_type', WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER)
        //            ->where("status", WarehouseStorageTask::STATUS_DRAFT)
        //            ->groupBy('commodity_id')
        //            ->get()->groupBy('commodity_id');
        foreach ($batchItems as $item) {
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
            'companyCode'   => $sfCommodity['company_code'],
            'warehouseCode' => $params['param']['warehouseCode'],
            'itemCode'      => $sfCommodity['sku_no'],
            'itemName'      => $sfCommodity['item_name'],
            'totalQty'      => $batchItem->mounted_count ?? 0,
            'availableQty'  => ($batchItem->mounted_count ?? 0) - $lockCommodityBackLog,
            'holdQty'       => $lockCommodityBackLog,
            'lotSeq'        => null,
            'grossWeight'   => $commodity ? SfTools::transferWeight($commodity->weight) : 0,
            'netWeight'     => $commodity ? SfTools::transferWeight($commodity->weight) : 0,
            // todo 暂定 长*宽*高
            'volume'        => $commodity ? (float)number_format(((float)$commodity->length * (float)$commodity->width * (float)$commodity->height), 3, '.', '') : 0.0,
            'price'         => $commodity->declareValue ?? 0.00,// 申报价值
            'lotAttrVO'     => [
                'goodsStatus' => self::GOODS_STATUS_NORMAL,
                'batchNum'    => $batchItem->storage_batch_id,//  todo 暂定储位批次号
                'mfgDate'     => null,
                'expDate'     => null,
                'recDate'     => $batchItem->put_on_at,// 批次上架时间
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
                'warehouses' => fn(Relation $query) => $query
                    ->where('warehouse_id', $warehouseId)
                    ->select(['commodity_id', 'warehouse_id', 'total_mounted_count', 'sorting_count'])
            ])
            ->select(['id', 'SKU', 'weight', 'length', 'width', 'height', 'declareValue'])
            ->paginate($params['pageSize'], ['*'], 'page', $params['currentPage']);

        $pageList = null;
        foreach ($commodities as $commodity) {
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
            'companyCode'   => $sfCommodityData['company_code'],
            'warehouseCode' => $params['param']['warehouseCode'],
            'itemCode'      => $sfCommodityData['sku_no'],
            'itemName'      => $sfCommodityData['item_name'],
            'totalQty'      => $warehouseStock->total_mounted_count ?? 0,
            'availableQty'  => ($warehouseStock->total_mounted_count ?? 0) - ($warehouseStock->sorting_count ?? 0) ?? 0,
            'holdQty'       => $warehouseStock->sorting_count,
            'lotSeq'        => null,
            'grossWeight'   => SfTools::transferWeight($commodity->weight),
            'netWeight'     => SfTools::transferWeight($commodity->weight),
            'volume'        => (float)number_format(((float)$commodity->length * (float)$commodity->width * (float)$commodity->height), 3, '.', ''),// todo 暂定 长*宽*高
            'price'         => $commodity->declareValue ?? 0.00,// 申报价值
            'lotAttrVO'     => [
                'goodsStatus' => self::GOODS_STATUS_NORMAL,
            ]
        ];
    }
}
