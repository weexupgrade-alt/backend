<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\CommodityChangeLog;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\CommoditiesController\UpdateRequest;
use App\Http\Requests\Traits\AdminCommoditiesController\IndexRequest;
use App\Http\Requests\Traits\AdminCommoditiesController\ShowRequest;
use App\Jobs\SfExpress\SfSkuInfoChangePush;
use App\Jobs\Temu\SkuInfoChangePush;
use App\Models\TemuSkuMap;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Commodity\CommoditiesHostExcelWriter;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Auth;
use DB;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

trait AdminCommoditiesController
{
    use ControllerHelpers;
    use ResponseJSON;

    public function __construct()
    {
        parent::__construct();
//        view()->share('routeNameSpace', $this->routeNameSpace());
//        view()->share('model', $this->getResourceModel());
//        view()->share('className', $this->getResourceModelName());
    }

    protected function routeNameSpace()
    {
        return 'admin.commodities';
    }

    public function index(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $userId = $request->input('userId');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $q = $request->input('q');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $commodityWarehouseTable = (new CommodityWarehouse())->getTable();
        $commodityTable = (new Commodity())->getTable();
        $commoditiesQuery = Commodity::query()
            ->orderBy('created_at')
            ->orderBy('id');

        $commodityModle = new Commodity();
        if (!$commodityModle->hasFullDataAccess($warehouseId)) {
            $commoditiesQuery =  $commoditiesQuery->whereHas('handleWarehouses', function (Builder $query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            });
        }

        $commoditiesQuery = $commoditiesQuery->select(DB::raw("*,
        (select COALESCE(SUM(total_mounted_count), 0) from {$commodityWarehouseTable}
        where {$commodityWarehouseTable}.commodity_id = {$commodityTable}.id
        and {$commodityWarehouseTable}.deleted_at IS NULL
        and {$commodityWarehouseTable}.warehouse_id = {$warehouseId}) as total_mounted_count"));

        // https://github.com/zipto/backend-app/issues/2758
        $specialWarehouse = Warehouse::byCode('ON1');
        /**
         * @psalm-suppress NoInterfaceProperties
         */
        if (
            $specialWarehouse && $warehouseId == $specialWarehouse->id &&
            Auth::guard('admin')->user()->role->name == 'OPERATION_MANAGER'
        ) {
            // 获取ON1仓库的所有大宗头程、大宗订单、退仓订单，其中出现过的user_id；
            $bulkOutboundUserIds = \App\OutboundOrder::select('user_id')
                ->where('warehouse_id', $warehouseId)
                ->distinct();

            $returnPlanUserIds = \App\ReturnPlanEntry::select('user_id')
                ->where('warehouse_id', $warehouseId)
                ->distinct()
                ->union($bulkOutboundUserIds);

            $bulkWarehouseUserIds = \App\InboundOrder::select('user_id')
                ->where('warehouse_id', $warehouseId)
                ->distinct()
                ->union($returnPlanUserIds)
                ->pluck('user_id');

            Helper::writeLog('on1_operation_manager_bulk_warehouse_user_ids', [
                'warehouse_id' => $warehouseId,
                /**
                 * @psalm-suppress NoInterfaceProperties
                 */
                'admin_role' => Auth::guard('admin')->user()->role->name,
                /**
                 * @psalm-suppress NoInterfaceProperties
                 */
                'admin_user_id' => Auth::guard('admin')->user()->id,
                /**
                 * @psalm-suppress NoInterfaceProperties
                 */
                'admin_user_name' => Auth::guard('admin')->user()->username,
                'bulk_outbound_orders_user_ids' => $bulkOutboundUserIds->pluck('user_id'),
                'union_return_plan_entries_user_ids' => $returnPlanUserIds->pluck('user_id'),
                'union_bulk_warehouse_entries_user_ids' => $bulkWarehouseUserIds,
            ]);
            $commoditiesQuery = $commoditiesQuery->whereIn('user_id', $bulkWarehouseUserIds);
        }

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        if ($q) {
            list($field, $search) = explode('|', $q);

            if ($request->ajax() && $field && $search) {
                $commoditiesQuery = $commoditiesQuery->withoutGlobalScope(
                    \App\Scopes\DataAccessScope::class
                );
            }

            $commoditiesQuery = $commoditiesQuery->where($field, $search);

            // 大宗商品查询，条码查询未查询到对应的商品，从产品修改记录查询是否有对应条码的修改记录，有则返回对应的商品
            if (
                'barCode' == $field
                && 0 == $commoditiesQuery->count()
            ) {
                $commodityIds = self::getCommodityIdsBeforeSKUOrBarCodeUpdate($search);

                // 有修改记录则查出对应的商品
                if (!empty($commodityIds)) {
                    $commodities = Commodity::query()
                        ->select(DB::raw("*,
                            (select COALESCE(SUM(total_mounted_count), 0) from {$commodityWarehouseTable}
                            where {$commodityWarehouseTable}.commodity_id = {$commodityTable}.id
                            and {$commodityWarehouseTable}.deleted_at IS NULL
                            and {$commodityWarehouseTable}.warehouse_id = {$warehouseId}) as total_mounted_count"))
                        ->whereIn('id', $commodityIds)
                        ->paginate(request('perPage', 50));

                    // 在商品中返回旧的条码或SKU以及修改记录
                    /** @psalm-suppress UndefinedInterfaceMethod  */
                    $collect = $commodities->getCollection()->transform(function ($commodity) use ($search) {
                        $commodity->oldBarCodeOrSKU = $search;
                        return $commodity;
                    });

                    /** @psalm-suppress UndefinedInterfaceMethod  */
                    $commodities->setCollection($collect->values());
                    return $this->response($commodities);
                }
            }
        }

        if ($isEnabled == 'true') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'enabled');
        } elseif ($isEnabled == 'false') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'disabled');
        }

        if ($barCode) {
            $queryBarCode = explode(',', $barCode);

            if (count($queryBarCode) > 1) {
                $commoditiesQuery = $commoditiesQuery->bySKU($queryBarCode);
            } else {
                $qBarCode = array_pop($queryBarCode);
                $commoditiesQuery = $commoditiesQuery->bySKU($qBarCode);
            }
        }

        if ($userId) {
            $commoditiesQuery = $commoditiesQuery->where('user_id', $userId);
        }

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', $name)
                      ->orWhere('declareEnglishName', $name);
            });
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if ($ids) {
                $commoditiesQuery->whereIn('id', explode(',', $ids));
            }
            if ($request->input('getIds') === true) { // 获取 IDS 用于大批量产品导出
                return $commoditiesQuery;
            } elseif ($request->input('getExportList') === true) { // 获取导出信息
                $list = $commoditiesQuery->get();
                $model = new Warehouse();
                foreach ($list as &$v) {
                    $v->getTotalCount = $model->getTotalCount($v, $warehouseId);
                    $v->category = $v->category_name;
                }
                return $list;
            } else {
                /** @var Warehouse $warehouse */
                $warehouse = Warehouse::query()->find($warehouseId);
                //创建任务
                $user = Auth::guard('admin')->user();
                try {
                    $params = array_merge(
                        $request->all(),
                        [
                            'warehouseId' => $warehouseId,
                            'AdminUserId' => $user->id,
                        ]
                    );
                    $makeData = CommoditiesHostExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        $user,
                        [
                            'taskHash'    => $params,
                            'concurrency' => CommoditiesHostExcelWriter::$concurrency,
                        ],
                        $startTime
                    );
                    $dataRedis['id'] = $makeData->getModelId();
                    $dataRedis['warehouseId'] = $warehouseId;
                    $dataRedis['warehouseCode'] = $warehouse->code;
                    $dataRedis['params'] = $params;
                    $dataRedis['exportName'] = CommoditiesHostExcelWriter::getExcelName($user->id, $warehouse->code);
                    // 抛入异步服务处理excel导出
                    $res = (new AsyncTaskService())
                        ->redisLPush(CommoditiesHostExcelWriter::TYPE, $dataRedis);
                    return $this->response([
                        'res'      => $res,
                        'taskName' => $dataRedis['exportName'],
                        'id'       => $makeData->getModelId()
                    ]);
                } catch (LogicException | Exception $e) {
                    $message = $e->getMessage();
                    $traceText = $e->getTraceAsString();
                    Feishu::sendNotifyText(
                        CommoditiesHostExcelWriter::$name . "异常信息 {$message}",
                        Feishu::LEVEL_WARN,
                        [
                            Feishu::TAG_ASYNC,
                        ]
                    );
                    Helper::writeLog(
                        'async_excel_writer_log',
                        CommoditiesHostExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                    );
                    throw new LogicException($e->getMessage());
                }
            }
        }

        $commodities = $commoditiesQuery->paginate(request('perPage', 50));

        return $this->response($commodities);
    }

    public function show($id, ShowRequest $request)
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $commodity = Commodity::query()->find($id);
//        if ($this->getResourceModelName() == Commodity::class) {
        $commodity->total_mounted_count = $commodity->warehouseMountedCountRealTime($warehouseId);
//        }

        return $this->response($commodity);
    }

    public function update($id, UpdateRequest $request)
    {
        $commodity = Commodity::query()->find($id);

        $rules = Commodity::$rules; // 历史长度小于5的仍然可以提交 保留该逻辑 ，如果系统中所有的 SKU 和条码都是 5 位以上，可以删除该逻辑 msg：gzy
        // 兼容历史数据，历史长度小于5的仍然可以提交
        if (strlen($commodity->barCode) < 5) {
            $rules['barCode'] = array_diff($rules['barCode'], ['min:5']);
        }
        if (strlen($commodity->SKU) < 5) {
            $rules['SKU'] = array_diff($rules['SKU'], ['min:5']);
        }
        $this->validate($request, $rules);

        $data = $request->all();
        $errorMessage = null;

        $image = $request->input('image');
        if ($image) {
            if (
                starts_with($image, 'bulk-commodities/') ||
                starts_with($image, 'images/') ||
                starts_with($image, 'commodities/')
            ) {
                //pass
            } else {
                return $this->response([], 'Image url must starts with commodities/', 422);
            }
        }

        try {
            $commodity->update($data);
            // temu商品信息变更推送-管理端
            if (TemuSkuMap::where('user_id', $commodity->user_id)->exists()) {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                SkuInfoChangePush::dispatch($commodity->id, $commodity->user_id, $data, $commodity->toArray(), Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:sku-info-change');
            }
            // 顺丰商品信息变更推送-管理端
            if (SfTools::getSfUserId() == $commodity->user_id) {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                SfSkuInfoChangePush::dispatch($commodity->id, $commodity->user_id, $data, $commodity->toArray())->onQueue('sf-express:sku-info-change');
            }
        } catch (LogicException $ex) {
            $errorMessage = $ex->getMessage();
        }

        if ($errorMessage) {
            return $this->response(['redirect' => $this->routeNameSpace() . '.index'], $errorMessage, 400);
        }

        return $this->response(['redirect' => $this->routeNameSpace() . '.index']);
    }

    /**
     * 根据 SKU 或 barCode 查询
     * @param string $skuOrBarcode
     * @return array
     * @throws InvalidArgumentException
     */
    public static function getCommodityIdsBeforeSKUOrBarCodeUpdate(string $skuOrBarcode)
    {
        // 查询是否有对应条码或SKU的修改记录
        $commodityIds = CommodityChangeLog::query()
            ->where(function (Builder $query) use ($skuOrBarcode) {
                $query->where('old_SKU', $skuOrBarcode)
                    ->orWhere('old_barCode', $skuOrBarcode);
            })
            ->pluck('commodity_id')
            ->toArray();

        if (!empty($commodityIds)) {
            // 拿取这些产品对应唯一产品的id
            return \Illuminate\Support\Facades\DB::table('v2_commodities')
                ->whereIn('id', $commodityIds)
                ->pluck('unique_commodity_id')
                ->unique()
                ->toArray();
        }

        return [];

        // 没有修改记录时，查询条码或SKU是否在产品处理计划中，在则查询目标产品的条码或者SKU对应的产品
//        if (empty($commodityIds)) {
//            $commodityPlans = CommodityPlan::query()
//                ->with('toCommodity')
//                ->where(function (Builder $query) use ($skuOrBarcode) {
//                    $query->where('from_SKU', $skuOrBarcode)
//                        ->orWhere('from_barCode', $skuOrBarcode);
//                })
//                ->get();
//            $toCommodityBarCodes = $commodityPlans->pluck('toCommodity.barCode')->toArray();
//
//            $commodityIds = Commodity::query()
//                ->withoutGlobalScope(DataTypeScope::class)
//                ->whereIn('barCode', $toCommodityBarCodes)
//                ->pluck('id')
//                ->toArray();
//        }
//        return $commodityIds;
    }
}
