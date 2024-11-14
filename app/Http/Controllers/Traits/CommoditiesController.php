<?php

namespace App\Http\Controllers\Traits;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Traits\CommoditiesController\EditRequest;
use App\Http\Requests\Traits\CommoditiesController\IndexRequest;
use App\Http\Requests\Traits\CommoditiesController\ShowRequest;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\CommoditiesExcelWriter;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\ExcelReader\CommodityReader;
use App\Jobs\Temu\SkuInfoChangePush;
use App\Models\TemuSkuMap;
use App\Services\ExcelReader\MutipleSheetReader;
use App\Services\Notify\Feishu;
use App\UniqueCommodity;
use App\Services\SnowflakeService;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use Exception;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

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
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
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
        where {$commodityWarehouseTable}.commodity_id = unique_commodities.id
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

            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            try {
                $dataRedis['warehouseId'] = $warehouseId;
                $dataRedis['warehouseCode'] = $warehouse->code;
                $dataRedis['exportName'] = CommoditiesExcelWriter::getExcelName(Auth::user()->id, $warehouse->code);
                $list = $commoditiesQuery->get();
                $model = new Warehouse();
                foreach ($list as &$v) {
                    $v->getTotalCount = $model->getTotalCount($v, $warehouseId);
                    $v->category = $v->category_name;
                }
                $dataRedis['list'] = $list;
                $makeData = CommoditiesExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    Auth::user(),
                    [
                        'taskHash' => [
                            'barCode'     => $barCode,
                            'full'        => $full,
                            'categoryId'  => $categoryId,
                            'name'        => $name,
                            'isEnabled'   => $isEnabled,
                            'needStorage' => $needStorage,
                            'exportExcel' => $exportExcel,
                            'ids'         => $ids
                        ],
                        'concurrency' => CommoditiesExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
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
                    CommoditiesExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }
        if ($full) {
            $commodities = $commoditiesQuery->get();
        } else {
            $commodities = $commoditiesQuery->paginate(50);
        }
        // 是否带库存查询
        if ($needStorage) {
            $countGroupByType = WarehousesStorage::getCountGroupByType($commodities->pluck('id'), $warehouseId);
            foreach ($commodities as $commodity) {
                $commodity->in_stock_count_detail = $countGroupByType[$commodity->id];
                $commodity->in_stock_count = $commodity->in_stock_count_detail['total'];
            }
        }

        // 小包查询库数量
        foreach ($commodities as $commodity) {
            $commodity->total_mounted_count = $commodity->totalCountByWarehouse($warehouseId);
        }

        return $this->response($commodities);
    }

    public function batchStore(Request $request)
    {
        /** @var User|null $user */
        $user = \Auth::user();
        $reader = new CommodityReader($user->id);
        try {
            $response = $reader->getCollection($request->file('file'));
            return $this->response($response);
        } catch (\PhpOffice\PhpSpreadsheet\Exception) {
            // 当用户上传的产品信息为空时，会触发该异常
            // 异常信息 Start row (2) is beyond highest row (1)
            throw new LogicException("没找到产品信息，请检查后重新提交");
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException($message);
        } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
            $failures = $e->failures();
            $err = "";
            foreach ($failures as $failure) {
                foreach ($failure->errors() as $error) {
                    $err .= "Line: " . $failure->row() . " " . $error . "; \n";
                }
            }
            $message = $e->getMessage();
            Helper::writeLog('async_excel_reader_log', $message);
            throw new LogicException($err);
        }
    }

    public function store(Request $request)
    {
        $rules = Commodity::$rules;

        // 添加唯一性校验
//        $rules['SKU'][] = Rule::unique('v2_commodities')->whereNull('deleted_at');
        $rules['SKU'][] = Rule::unique('unique_commodities')->whereNull('deleted_at');
        $rules['barCode'][] = Rule::unique('unique_commodities')->whereNull('deleted_at');
//        $rules['barCode'][] = Rule::unique('v2_commodities')->whereNull('deleted_at');

        $this->validate($request, $rules);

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
//        if ($this->getResourceModelName() == BulkCommodity::class) {
        $commodity->fetchReturnPlanEntryError();
//        }

        return $this->response();
    }

    public function update(Request $request, $id)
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

        $rules = Commodity::$rules;

        $ignoreIds = [$commodity->id];

        // 添加唯一性校验(不包括自己，不包括 unique_commodity_id 相同的情况)
        $rules['SKU'][] = Rule::unique('unique_commodities')
            ->where(function (Builder $query) use ($ignoreIds) {
                return $query->whereNotIn('id', $ignoreIds);
            })
            ->whereNull('deleted_at');

        $rules['barCode'][] = Rule::unique('unique_commodities')
            ->where(function (Builder $query) use ($ignoreIds) {
                return $query->whereNotIn('id', $ignoreIds);
            })
            ->whereNull('deleted_at');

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
            SkuInfoChangePush::dispatch($commodity->id, $commodity->user_id, $data, $commodity->toArray())->onQueue('temu:sku-info-change');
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
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $commodity = Commodity::query()->find($id);
        if ($commodity) {
            $commodity->total_mounted_count = $commodity->warehouseMountedCountRealTime($warehouseId);
        }

        return $this->response($commodity);
    }

    public function destroy($id, Request $request)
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
