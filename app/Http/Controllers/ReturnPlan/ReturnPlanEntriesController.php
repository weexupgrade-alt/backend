<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/18
 * Time: 下午2:14
 */

namespace App\Http\Controllers\ReturnPlan;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\FileImportRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntriesController\BatchConfirmRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntriesController\ConfirmRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntriesController\IndexRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntriesController\ShowRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntriesController\UpdateRequest;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnPlanEntryReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Return\UserReturnPlanEntryExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Return\UserReturnPlanEntryWriter;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Carbon\Carbon;
use DB;
use Excel;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class ReturnPlanEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\ReturnPlanEntriesController;

    protected function beforeStore($request)
    {
        $data = $request->json('data');

        if (!$request->input('selected_cant_sold_barcodes') && isset($data['cant_sold_barcodes'])) {
            $data['cant_sold_barcodes'] = null;
        }

        return $data;
    }

    /**
     * @throws LogicException
     * 计划退仓批量异步导入
     */
    public function batchStore(FileImportRequest $request): JsonResponse
    {
        $reader = new ReturnPlanEntryReader();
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

    public function create()
    {
        return $this->response([
            'commodities' => $this->getCommodities(),
            'createUrl' => route($this->routeNameSpace() . '.store'),
            'redirectUrl' => route($this->routeNameSpace() . '.index'),
        ]);
    }

    public function edit($id, ShowRequest $request)
    {
        $return_plan = $this->getResourceQuery()->with('boxes.items')
            ->where(['user_id' => Auth::user()->id])
            ->where('id', $id)
            ->firstOrFail();

        return $this->response([
            'commodities' => $this->getCommodities(),
            'returnPlan' => $return_plan,
            'createUrl' => route($this->routeNameSpace() . '.update', $return_plan),
            'redirectUrl' => route($this->routeNameSpace() . '.index'),
        ]);
    }

    /**
     * @throws LogicException
     */
    public function index(IndexRequest $request)
    {
        $state = $request->input('state');
        $entryId = $request->input('entryId', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel = $request->input('exportExcel');
        $sku = $request->input('SKU');
        $removeTime = false;
        $from = Carbon::now()->subMonths(3)->startOfDay();
        $to = Carbon::now()->endOfDay();
        $resourcesQuery = $this->getResourceQuery()
            ->where(['user_id' => Auth::user()->id])
            ->where('warehouse_id', $warehouseId)
            ->excludeImporting();

        if (isset($entryId)) {
            $resourcesQuery->where('entryId', $entryId)
                ->OrwhereHas('boxes', function ($query) use ($entryId) {
                    return $query->where('trackingNumber', $entryId);
                });
            $removeTime = true;
        }
        if ($sku) {
            $resourcesQuery->whereHas('items', function ($query) use ($sku) {
                $query->whereHas('commodity', function ($commodityQuery) use ($sku) {
                    $commodityQuery->where('SKU', $sku);
                });
            });
            $removeTime = true;
        }
        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            if (!$removeTime && $from->copy()->endOfDay()->diffInMonths($to) > 3) {
                throw new LogicException(Helper::trans('return-plan-entries.export-time-range-exceeded'));
            }
        }
        if (!$removeTime) {
            $resourcesQuery->whereBetween('created_at', [$from, $to]);
        }
        $countQuery = clone $resourcesQuery;

        if ($state) {
            if ($state == ReturnPlanEntry::SHOW_STATE_DELETED) {
                $resourcesQuery = $resourcesQuery->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at');
            } else {
                $resourcesQuery = $resourcesQuery->orderBy('id', 'desc')->where('state', $state);
            }
        } else {
            $resourcesQuery = $resourcesQuery->orderBy('id', 'desc');
        }

        if ($request->input('exportExcel')) {
            $startTime = date('Y-m-d H:i:s', time());
            //创建任务
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $dataRedis['exportName'] = UserReturnPlanEntryExcelWriter::getExcelName(Auth::user()->id, $warehouse->code);
            $dataRedis['list'] = (new UserReturnPlanEntryWriter(
                ['resources' => $resourcesQuery->with('warehouse')->get()],
                $dataRedis['exportName']
            ))->toDataArray();
            try {
                $makeData = UserReturnPlanEntryExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    \auth()->user(),
                    [
                        'taskHash' => [
                            'state'       => $state,
                            'entryId'     => $entryId,
                            'warehouseId' => $warehouseId,
                            'SKU'         => $sku,

                        ],
                        'concurrency' => UserReturnPlanEntryExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(UserReturnPlanEntryExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    UserReturnPlanEntryExcelWriter::$name . "异常信息 {$message}",
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_ASYNC,
                    ]
                );
                Helper::writeLog(
                    'async_excel_writer_log',
                    UserReturnPlanEntryExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                );
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        $resources = $resourcesQuery->paginate(50);

        $draftCountQuery = clone $countQuery;
        $draftCount = $draftCountQuery->where('state', 'draft')->count();
        $confirmedCountQuery = clone $countQuery;
        $confirmedCount = $confirmedCountQuery->where('state', 'confirmed')->count();
        $checkingCountQuery = clone $countQuery;
        $checkingCount = $checkingCountQuery->where('state', 'checking')->count();
        $checkedCountQuery = clone $countQuery;
        $checkedCount = $checkedCountQuery->where('state', 'checked')->count();
        $deletedCountQuery = clone $countQuery;
        $deletedCount = $deletedCountQuery->withTrashed()->whereNotNull('deleted_at')->count();

        return $this->response([
            'data' => $resources,
            'meta' => compact(
                'checkingCount',
                'draftCount',
                'confirmedCount',
                'checkedCount',
                'deletedCount'
            )
        ]);
    }

    public function update($id, UpdateRequest $request)
    {
        $boxes = $request->input('data.boxes');

        $warehouseEntry = $this->findResourceById($id);
        $data = $this->beforeStore($request);

        DB::transaction(function () use ($data, $boxes, $warehouseEntry) {
            $warehouseEntry->update($data);

            foreach ($warehouseEntry->boxes as $box) {
                $box->items()->each(function ($boxItem) {
                    $boxItem->delete();
                });
                $box->delete();
            }

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            foreach ($boxes as $index => $value) {
                $boxData = ['boxId' => $value['box_id']];
                if (isset($value['trackingNumber'])) {
                    $boxData['trackingNumber'] = $value['trackingNumber'];
                }
                $box = new $warehouseEntryBoxModelName($boxData);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $box->items()->save($boxItem);
                }

                $warehouseEntry->boxes()->save($box);
            }
        });

        return $this->response();
    }

    public function batchConfirm(BatchConfirmRequest $request)
    {
        $ids = $request->input('ids');
        $returnPlans = $this->chainResourceQuery($this->getResourceQuery()->whereIn('id', $ids))->get();
        $res = [
            'success' => 0,
            'fail' => 0
        ];

        foreach ($returnPlans as $plan) {
            try {
                $this->confirmEntry($plan);
                $res['success'] += 1;
            } catch (Exception $exception) {
                $res['fail'] += 1;
            }
        }

        return $this->response($res);
    }

    public function confirm(ConfirmRequest $request, $id)
    {
        $return_plan = $this->findResourceById($id);
        try {
            $this->confirmEntry($return_plan);
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }

        return $this->response();
    }

    protected function confirmEntry($entry)
    {
        \DB::transaction(function () use ($entry) {
            foreach ($entry->boxes as $box) {
                $tracking = $box->trackingNumber;

                if (!$tracking) {
                    throw new LogicException(Helper::trans("exceptions.tracking-required"));
                }

                $existCheck = ReturnPlanEntryBox::query()
                    ->whereHas('entry', function ($query) {
                        $query->where('state', '!=', 'draft');
                    })
                    ->where('trackingNumber', $tracking)
                    ->first();

                if ($existCheck) {
                    throw new LogicException(Helper::trans('return-plan-entries.tracking-exists', ['tracking' => $tracking]));
                }
            }
            $entry->runEvent('confirm');
        });
    }

    public function show($id, ShowRequest $request)
    {
        $entry = $this->findResourceById($id, 'boxes');
        if (empty($entry)) {
            throw new LogicException(Helper::trans('return-plan-entries.entry-not-found'));
        }
        return $this->response($entry);
    }
}
