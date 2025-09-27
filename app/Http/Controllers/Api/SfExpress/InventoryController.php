<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Exceptions\LogicException;
use App\Models\SfExpress\SfCommodity;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\logic\SfInventoryLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Warehouse;
use Exception;
use Illuminate\Http\Request;
use Throwable;

class InventoryController extends SfExpressController
{
    private const SEARCH_TYPE_SKU = '1';// SKU聚合查询
    private const SEARCH_TYPE_BATCH = '2';// 批次聚合查询

    /**
     * @desc    3.30 库存查询分页接口
     *
     * 支持两种查询类型：
     * - SKU聚合查询：返回每个SKU在仓库中的总库存信息
     * - 批次聚合查询：返回每个批次的详细库存信息
     *
     * @param  Request  $request  请求参数
     *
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

        // 获取仓库ID
        $warehouseId = $this->getWarehouseIdFromCode($requestParams['warehouseCode']);
        if (is_null($warehouseId)) {
            return $this->formatSuccessResponse(SfInventoryLogic::buildNoDataExceptionResponse($requestParams));
        }

        // 获取顺丰商品数据
        $sfCommodityData = $this->getSfCommodityData($requestParams);
        if ($sfCommodityData['items']->isEmpty()) {
            return $this->formatSuccessResponse(SfInventoryLogic::buildNoDataExceptionResponse($requestParams));
        }

        // 根据搜索类型处理库存数据
        $inventoryData = $requestParams['searchType'] === self::SEARCH_TYPE_BATCH
            ? SfInventoryLogic::processBatchInventory($sfCommodityData, $warehouseId, $params)
            : SfInventoryLogic::processSkuInventory($sfCommodityData, $warehouseId, $params);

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
            throw new LogicException($validator->errors()->first());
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
            'pageSize'            => ['required', 'integer', 'max:50'],// 每页数量
            'param'               => ['required', 'array'],// 参数
            'param.companyCode'   => ['required', 'string', 'max:255'],// 货主编码
            'param.warehouseCode' => ['required', 'string', 'max:255'],// 仓库编码
            'param.invRecDate'    => ['nullable', 'date'],// todo 入库日期(上架日期) 暂定批次查询可用
            'param.searchType'    => ['required', 'in:' . self::SEARCH_TYPE_SKU . ',' . self::SEARCH_TYPE_BATCH],// 查询类型
            'param.itemCode'      => ['nullable', 'string', 'max:255'],// 商品SKU
        ];
    }

    /**
     * 获取仓库ID
     * 根据顺丰仓库编码映射到本地仓库编码，再查询获取ID
     *
     * @param  string  $warehouseCode
     *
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
     *
     * @param  array  $params  请求参数
     *
     * @return array
     * @throws Exception
     */
    private function getSfCommodityData(array $params): array
    {
        if (is_null($params['itemCode'])) {
            // 为 null 查询所有商品
            $sfCommodities = SfCommodity::query()
                ->where('company_code', $params['companyCode'])
                ->get();
        } else {
            $itemCodes = $this->getItemCode($params['itemCode']);

            $sfCommodities = SfCommodity::query()
                ->whereIn('sku_no', $itemCodes)
                ->where('company_code', $params['companyCode'])
                ->get();
        }

        return [
            'items'        => $sfCommodities,
            'commodityIds' => $sfCommodities->pluck('commodity_id')->toArray(),
            'commodityMap' => $sfCommodities->keyBy('commodity_id')->toArray(),
        ];
    }

    /**
     * SKU解析
     * 兼容批量查询，支持数组、逗号分割字符串
     *
     * @param $itemCode  //SF-SKU
     *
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
