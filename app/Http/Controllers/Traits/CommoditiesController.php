<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\FileImportRequest;
use App\Http\Requests\Home\CommoditiesController\DestroyRequest;
use App\Http\Requests\Home\CommoditiesController\StoreRequest;
use App\Http\Requests\Home\CommoditiesController\UpdateRequest;
use App\Http\Requests\Traits\CommoditiesController\EditRequest;
use App\Http\Requests\Traits\CommoditiesController\IndexRequest;
use App\Http\Requests\Traits\CommoditiesController\ShowRequest;
use App\Jobs\SfExpress\SfSkuInfoChangePush;
use App\Jobs\Temu\SkuInfoChangePush;
use App\Models\TemuSkuMap;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Commodity\CommodityReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Commodity\CommoditiesExcelWriter;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorage;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait CommoditiesController
{
    use ControllerHelpers;
    use PrintAction;
    use ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('routeNameSpace', $this->routeNameSpace());
        view()->share('model', $this->getResourceModel());
        view()->share('className', $this->getResourceModelName());
        view()->share('modelName', $this->getResourceModel()->modelName());
    }

    /**
     * @throws LogicException
     */
    public function index(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $full = $request->input('full');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $needStorage = $request->input('needStorage');
        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $commodityWarehouseTable = (new CommodityWarehouse())->getTable();
        $query = Commodity::query();

        if ($full) {
            $query = $query->withoutDisabled();
        }

        $query = $query->select(DB::raw("*,
    (
        select COALESCE(SUM(total_mounted_count), 0) from {$commodityWarehouseTable}
        where {$commodityWarehouseTable}.commodity_id = commodities.id
        and {$commodityWarehouseTable}.deleted_at IS NULL
        and {$commodityWarehouseTable}.warehouse_id = {$warehouseId}) as total_mounted_count"));

        $commoditiesQuery = $query->where('user_id', Auth::user()->id)
            ->orderBy('created_at')
            ->orderBy('id');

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

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
            })
                ->where('user_id', Auth::user()->id)
                ->orderBy('id');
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
                try {
                    $dataRedis['exportName'] = CommoditiesExcelWriter::getExcelName(Auth::user()->id, $warehouse->code);
                    $dataRedis['warehouseId'] = $warehouseId;
                    $dataRedis['warehouseCode'] = $warehouse->code;
                    $params = array_merge(
                        $request->all(),
                        [
                            'warehouseId' => $warehouseId,
                            'UserId' => Auth::id(),
                        ]
                    );
                    $makeData = CommoditiesExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        Auth::user(),
                        [
                            'taskHash' => $params,
                            'concurrency' => CommoditiesExcelWriter::$concurrency,
                        ],
                        $startTime
                    );
                    $dataRedis['id'] = $makeData->getModelId();
                    $dataRedis['params'] = $params;
                    $res = (new AsyncTaskService())
                        ->redisLPush(CommoditiesExcelWriter::TYPE, $dataRedis);
                    return $this->response([
                        'res' => $res,
                        'taskName' => $dataRedis['exportName'],
                        'id' => $makeData->getModelId()]);
                } catch (LogicException | Exception $e) {
                    $message = $e->getMessage();
                    $traceText = $e->getTraceAsString();
                    Feishu::sendNotifyText(
                        CommoditiesExcelWriter::$name . "异常信息 {$message}",
                        Feishu::LEVEL_WARN,
                        [
                            Feishu::TAG_ASYNC,
                        ]
                    );
                    Helper::writeLog(
                        'async_excel_writer_log',
                        CommoditiesExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                    );
                    throw new LogicException($e->getMessage());
                }
            }
        }
        if ($full) {
            $commodities = $commoditiesQuery->get();
        } else {
            $commodities = $commoditiesQuery->paginate(50);
        }
        // 是否带库存查询
        if ($needStorage) {
            $countGroupByType = WarehouseStorage::getCountGroupByType($commodities->pluck('id'), $warehouseId);
            foreach ($commodities as $commodity) {
                $commodity->in_stock_count_detail = $countGroupByType[$commodity->id];
                $commodity->in_stock_count = $commodity->in_stock_count_detail['total'];
            }
        }

        //按500一批来批量查询库数量
        $commodities->chunk(500)->map(function ($chunkCommodities) use ($warehouseId) {
            $ids = $chunkCommodities->pluck('id');
            $commodityTotalMountedCount = CommodityWarehouse::query()
                ->where(['warehouse_id' => $warehouseId])
                ->whereIn('commodity_id', $ids)->get()
                ->pluck('total_mounted_count', 'commodity_id');
            foreach ($chunkCommodities as $commodity) {  /** @phpstan-ignore-line */
                $commodity->total_mounted_count = $commodityTotalMountedCount[$commodity->id] ?? 0;
            }
            return $chunkCommodities;
        });

        return $this->response($commodities);
    }

    /**
     * @throws LogicException
     */
    public function batchStore(FileImportRequest $request): JsonResponse
    {
        $reader = new CommodityReader();
        try {
            $response = $reader->pushAsyncTask($request->file('file'));
            return $this->response($response);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            Helper::writeLog('async_excel_writer_log', $message);
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
        }
    }

    public function store(StoreRequest $request)
    {
        $data = $request->all();
        $image = $request->input('image');
        if ($image) {
            if (
                starts_with($image, 'bulk-commodities/') || starts_with($image, 'commodities/')
            ) {
                //pass
            } else {
                return $this->response([], 'Image url must starts with commodities/', 422);
            }
        }

        $data['user_id'] = \auth()->id();

        $commodity = $this->createCommodity($data);

        // 异常货物认领
//        if ($this->getResourceModelName() == Commodity::class) {
        $commodity->fetchReturnPlanEntryError();
//        }

        return $this->response();
    }

    public function update(UpdateRequest $request, $id)
    {
        $data = $request->all();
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

        //客户端不能更新重量尺寸
        unset($data['weight'], $data['length'], $data['width'], $data['height']);

        $commodity->update($data);
        // temu商品信息变更推送-用户端
        if (TemuSkuMap::where('user_id', $commodity->user_id)->exists()) {
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            SkuInfoChangePush::dispatch($commodity->id, $commodity->user_id, $data, $commodity->toArray(), Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:sku-info-change');
        }
        // 顺丰商品信息变更推送-用户端
        if (SfTools::getSfUserId() == $commodity->user_id) {
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            SfSkuInfoChangePush::dispatch($commodity->id, $commodity->user_id, $data, $commodity->toArray())->onQueue('sf-express:sku-info-change');
        }
        return $this->response(['redirect' => $this->routeNameSpace() . '.index']);
    }

    public function create()
    {
        return $this->response([
            'commodity' => $this->getResourceModel()
        ]);
    }

    public function edit($id, EditRequest $request)
    {
        $commodity = Commodity::query()->find($id);

        return $this->response($commodity);
    }

    public function show($id, ShowRequest $request)
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $commodity = Commodity::query()->find($id);
        if ($commodity) {
            $commodity->total_mounted_count = $commodity->warehouseMountedCountRealTime($warehouseId);
        }

        return $this->response($commodity);
    }

    public function destroy($id, DestroyRequest $request)
    {
        $commodity = Commodity::query()->find($id);
        if ($commodity) {
            $commodity->state = 'disabled';
            $commodity->save();
        }

        return $this->response();
    }

    public function enable($id, Request $request)
    {
        $commodity = Commodity::query()->find($id);
        $commodity->state = 'enabled';
        $commodity->save();

        return $this->response();
    }

    protected function createCommodity($data)
    {
        $commodity = Commodity::create($data);

        // 往「唯一产品」表插入一份
//        $uniqueCommodity = new UniqueCommodity($commodity->toArray());
//        $uniqueCommodity->id = $commodity->id;
//        $uniqueCommodity->save();

        // 更新商品的 unique_commodity_id
//        $commodity->unique_commodity_id = $uniqueCommodity->id;
//        $commodity->save();

        return $commodity;
    }

    protected function chainResourceQuery($query)
    {
        return $query->where('user_id', \auth()->id());
    }

    protected function findCommodity($id)
    {
        return $this->findResourceById($id);
    }
}
