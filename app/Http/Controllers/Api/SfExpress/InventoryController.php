<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Commodity;
use App\Models\SfExpress\SfCommodity;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Warehouse;
use App\WarehouseStorageBoxCommodity;
use Exception;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Throwable;

class InventoryController extends SfExpressController
{
    // 货品状态常量
    protected const GOODS_STATUS_NORMAL = 10;

    private const SEARCH_TYPE_SKU = '1';// SKU聚合查询
    private const SEARCH_TYPE_BATCH = '2';// 批次聚合查询

    // 重量单位转换（克转千克）
    private const  GRAM_TO_KG_RATIO = 1000;

    /**
     * @desc 3.30 库存查询分页接口
     *
     * 支持两种查询类型：
     * - SKU聚合查询：返回每个SKU在仓库中的总库存信息
     * - 批次聚合查询：返回每个批次的详细库存信息
     *
     * @param Request $request 请求参数
     * @return array 格式化的库存数据响应
     * @throws Throwable
     *
     * @example 请求示例:
     * {
     *   "currentPage": 1,
     *   "pageSize": 100,
     *   "param": {
     *     "companyCode": "EUZIEL",
     *     "warehouseCode": "MAD03DC",
     *     "searchType": "2",
     *     "itemCode": "LET619T14"
     *   }
     * }
     *
     *  TODO: 支持批量SKU查询（数组或逗号分隔字符串）暂时文档未确定是单个还是批量，这个方式也支持单个
     *  TODO: 文档 3.30 - 库存分页查询（按批次聚合）。请求与正常响应为 JSON，但错误响应目前为 XML，需向顺丰确认并统一格式
     */
    public function inventoryList(Request $request): array
    {
        // 验证请求参数
        $params = $this->validateRequestParams($request);
        if (isset($params['result']) && $params['result'] === false) {
            return $params; // 返回错误响应
        }

        $requestParams = $params['param'];
        $routeName = Route::currentRouteName();

        // 获取仓库ID
        $warehouseId = $this->getWarehouseIdFromCode($requestParams['warehouseCode']);
        if (is_null($warehouseId)) {
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_ORDER_NOT_FOUND_WAREHOUSE);
        }

        // 获取顺丰商品数据
        $sfCommodityData = $this->getSfCommodityData($requestParams);
        if ($sfCommodityData['items']->isEmpty()) {
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_ORDER_NOT_FOUND_COMMODITY);
        }

        // 根据搜索类型处理库存数据
        $inventoryData = $requestParams['searchType'] === self::SEARCH_TYPE_BATCH
            ? $this->processBatchInventory($sfCommodityData, $warehouseId, $params)
            : $this->processSkuInventory($sfCommodityData, $warehouseId, $params);

        return $this->formatSuccessResponse($inventoryData);
    }

    /**
     * 验证请求参数
     */
    private function validateRequestParams(Request $request): array
    {
        $params = $request->all();
        $validator = validator($params, $this->getRules());

        if ($validator->fails()) {
            $routeName = Route::currentRouteName();
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_MISSING_REQUIRED);
        }

        return $params;
    }

    /**
     * @desc 获取请求参数验证规则
     * @return array 验证规则数组
     */
    public function getRules(): array
    {
        return [
            'currentPage'         => ['required', 'integer', 'min:1'],// 当前页码
            'pageSize'            => ['required', 'integer', 'max:100'],// 每页数量
            'param'               => ['required', 'array'],// 参数
            'param.companyCode'   => ['required', 'string', 'max:255'],// 货主编码
            'param.warehouseCode' => ['required', 'string', 'max:255'],// 仓库编码
            'param.invRecDate'    => ['nullable', 'date'],// todo 入库日期(上架日期) 暂定批次查询可用
            'param.searchType'    => ['required', 'in:' . self::SEARCH_TYPE_SKU . ',' . self::SEARCH_TYPE_BATCH],// 查询类型
            'param.itemCode'      => ['required', 'string', 'max:255'],// 商品SKU
        ];
    }

    /**
     * 获取仓库ID
     * 根据顺丰仓库编码映射到本地仓库编码，再查询获取ID
     * @param string $warehouseCode
     * @return int|null
     */
    private function getWarehouseIdFromCode(string $warehouseCode): ?int
    {
        $mappedCode = SfTools::$warehouseCodeMap[$warehouseCode] ?? null;

        if (is_null($mappedCode)) {
            return null;
        }

        return Warehouse::query()->where('code', $mappedCode)->value('id');
    }

    /**
     * @desc 获取顺丰商品数据
     * @param array $params 请求参数
     * @return array
     * @throws Exception
     */
    private function getSfCommodityData(array $params): array
    {
        $itemCodes = $this->getItemCode($params['itemCode']);

        $sfCommodities = SfCommodity::query()
            ->whereIn('sku_no', $itemCodes)
            ->where('company_code', $params['companyCode'])
            ->get();

        return [
            'items'        => $sfCommodities,
            'commodityIds' => $sfCommodities->pluck('commodity_id')->toArray(),
            'commodityMap' => $sfCommodities->keyBy('commodity_id')->toArray(),
        ];
    }

    /**
     * SKU解析
     * 兼容批量查询，支持数组、逗号分割字符串
     * @param $itemCode //SF-SKU
     * @return array
     */
    public function getItemCode($itemCode): array
    {
        if (is_array($itemCode)) {
            return $itemCode;
        }
        if (is_string($itemCode) && str_contains($itemCode, ',')) {
            return array_map('trim', explode(',', $itemCode));
        }
        return [$itemCode];
    }

    /**
     * @desc 处理批次库存查询
     * @param array $sfCommodityData // SF 商品数据
     * @param int $warehouseId // 仓库ID
     * @param array $params // 查询参数
     */
    private function processBatchInventory(array $sfCommodityData, int $warehouseId, array $params): array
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

        $pageList = [];

        // 统计批次的锁定库存数量
        $lockCommodityBackLogs = WarehouseStorageCommodityBacklog::query()
            ->selectRaw("sum(count) as lock_count,batch_id,commodity_id")
            ->where('warehouse_id', $warehouseId)
            ->whereIn('commodity_id', $sfCommodityData['commodityIds'])
            ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT)
            ->groupBy('batch_id', 'commodity_id')
            ->get()->keyBy('batch_id');

//        //同区域转移锁定数量 todo：待确定同区域转移锁定数量是否计入锁定，因为同区域转移锁定数量关联不到批次，等后续确定一下再确定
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
            $pageList[] = $this->buildBatchInventoryItem($sfCommodity, $item, $lockCommodityBackLogs);
        }

        return $this->buildPaginationResponse($batchItems, $pageList);
    }

    /**
     * @desc 构建批次库存项目数据 - 批次查询 - searchType = 2
     * @param array $sfCommodity SF-商品数据
     * @param $batchItem
     * @param $lockCommodityBackLogs // 批次-锁定库存
     * @return array
     */
    private function buildBatchInventoryItem(array $sfCommodity, $batchItem,$lockCommodityBackLogs): array
    {
        $commodity = $batchItem->commodity;
        // 批次-锁定库存
        $lockCommodityBackLog = $lockCommodityBackLogs->get($batchItem->id)->lock_count ?? 0;
        return [
            'companyCode'  => $sfCommodity['company_code'],
            'itemCode'     => $sfCommodity['sku_no'],
            'itemName'     => $sfCommodity['item_name'],
            'totalQty'     => $batchItem->mounted_count ?? 0,// todo 暂定库存总数
            'availableQty' => ($batchItem->mounted_count ?? 0) - $lockCommodityBackLog,// todo 暂定可用库存（库存总数 - 锁定库存）
            // todo 暂定锁定库存
            'holdQty'      => $lockCommodityBackLog,
            'lotSeq'       => null,//todo 未知
            // todo 暂定产品重量 需要 g 转 kg
            'grossWeight'  => $commodity ? SfTools::transferWeight($commodity->weight) : 0,
            // todo 暂定产品重量 需要 g 转 kg
            'netWeight'    => $commodity ? SfTools::transferWeight($commodity->weight) : 0,
            // todo 暂定 长*宽*高
            'volume'       => $commodity ? (float) number_format(((float)$commodity->length * (float)$commodity->width * (float)$commodity->height), 3, '.', '') : 0.0,
            'price'        => $commodity->declareValue ?? 0.00,// 申报价值
            'lotAttrVO'    => [
                'goodsStatus' => self::GOODS_STATUS_NORMAL,//  todo 商品状态 文档中没有枚举 先默认给一个
                'batchNum'    => $batchItem->storage_batch_id,//  todo 暂定储位批次号
                'mfgDate'     => null,
                'expDate'     => null,
                'recDate'     => $batchItem->put_on_at,// 批次上架时间
            ]
        ];
    }

    /**
     * 构建分页响应结构
     */
    private function buildPaginationResponse($paginatedData, array $pageList): array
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
     * @desc 处理SKU聚合查询
     * @param $sfCommodityData // SF 商品数据
     * @param int $warehouseId // 仓库ID
     * @param array $params // 参数
     * @return array
     */
    private function processSkuInventory($sfCommodityData, int $warehouseId, array $params): array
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

        $pageList = [];
        foreach ($commodities as $commodity) {
            if (!isset($sfCommodityData['commodityMap'][$commodity->id])) {
                continue;
            }

            $warehouseStock = $commodity->warehouses->first();
            if (!$warehouseStock) {
                continue;
            }

            $sfCommodity = $sfCommodityData['commodityMap'][$commodity->id];
            $pageList[] = $this->buildSkuInventoryItem($sfCommodity, $commodity, $warehouseStock);
        }

        return $this->buildPaginationResponse($commodities, $pageList);
    }

    /**
     * @desc 构建SKU库存项目数据 - SKU 聚合查询 - searchType = 1
     * @param $sfCommodityData //SF-商品数据
     * @param $commodity //至美通商品数据
     * @param $warehouseStock //库存数据
     */
    private function buildSkuInventoryItem(array $sfCommodityData, $commodity, $warehouseStock): array
    {
        return [
            'companyCode'  => $sfCommodityData['company_code'],
            'itemCode'     => $sfCommodityData['sku_no'],
            'itemName'     => $sfCommodityData['item_name'],
            'totalQty'     => $warehouseStock->total_mounted_count ?? 0, // todo 暂定库存总数
            'availableQty' => ($warehouseStock->total_mounted_count ?? 0) - ($warehouseStock->sorting_count ?? 0) ?? 0,// todo 暂定可用库存
            // todo 暂定锁定库存
            'holdQty'      => $warehouseStock->sorting_count,
            'lotSeq'       => null,//todo 未知
            'grossWeight'  => SfTools::transferWeight($commodity->weight),// todo 暂定产品重量 需要 g 转 kg
            'netWeight'    => SfTools::transferWeight($commodity->weight),// todo 暂定产品重量 需要 g 转 kg
            'volume'       => (float) number_format(((float)$commodity->length * (float)$commodity->width * (float)$commodity->height), 3, '.', ''),// todo 暂定 长*宽*高
            'price'        => $commodity->declareValue ?? 0.00,// 申报价值
        ];
    }

    /**
     * @desc 格式化成功响应
     */
    private function formatSuccessResponse(array $data): array
    {
        return [
            'result'  => true,
            'code'    => '1',
            'message' => 'Success',
            'data'    => $data
        ];
    }
}
