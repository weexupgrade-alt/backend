<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/18
 * Time: 下午2:14
 */

namespace App\Http\Controllers\ReturnPlan;

use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\UserReturnPlanEntryExcelWriter;
use App\Services\ExcelWriter\UserReturnPlanEntryWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\User;
use App\Warehouse;
use DB;
use Excel;
use App\BulkCommodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\ExcelReader\ReturnPlanEntryReader;
use App\Services\ExcelReader\MutipleSheetReader;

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

    public function batchStore(Request $request)
    {
        /** @psalm-suppress NoInterfaceProperties */
        /** @var User|null $user */
        $user = \Auth::user();
        $reader = new ReturnPlanEntryReader($user->id);
        try {
            $response = $reader->getCollection($request->file('file'));
            return $this->response($response);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException($message);
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_writer_log', $message);
            throw new LogicException($message);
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

    public function edit($id)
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
    public function index(Request $request)
    {
        $state = $request->input('state');
        $entryId = $request->input('entryId', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel = $request->input('exportExcel');
        $removeTime = false;
        $resourcesQuery = $this->getResourceQuery()
            ->where(['user_id' => Auth::user()->id])
            ->where('warehouse_id', $warehouseId);

        if (isset($entryId)) {
            $resourcesQuery->where('entryId', $entryId)
                ->OrwhereHas('boxes', function ($query) use ($entryId) {
                    return $query->where('trackingNumber', $entryId);
                });
            $removeTime = true;
        }
        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($exportExcel && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3 && !$removeTime) {
                throw new LogicException('导出时间范围不能超过三个月');
            }
            $removeTime = true;
        }
        $countQuery = clone $resourcesQuery;

        if ($state) {
            if ($state == ReturnPlanEntry::SHOW_STATE_DELETED) {
                $resourcesQuery = $resourcesQuery->orderBy('id', 'desc')->withTrashed()->whereNotNull('deleted_at');
            } else {
                $resourcesQuery = $resourcesQuery->orderBy('id', 'desc')->where('state', $state);
            }
        }

        if ($request->input('exportExcel')) {
            $startTime = date('Y-m-d H:i:s', time());
            //默认三个月
            if (!$removeTime) {
                $to = \now()->endOfDay();
                $from = $to->copy()->addMonths(-3)->startOfDay();
                $resourcesQuery->whereBetween('created_at', [$from, $to]);
            }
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
                    UserReturnPlanEntryExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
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

    public function update($id, Request $request)
    {
        $boxes = $request->input('data.boxes');

        $warehouseEntry = $this->findResourceById($id);
        $data = $this->beforeStore($request);

        DB::transaction(function () use ($data, $boxes, $warehouseEntry) {
            $warehouseEntry->update($data);

            foreach ($warehouseEntry->boxes as $box) {
                $box->items()->delete();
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

    public function batchConfirm(Request $request)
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

    public function confirm(Request $request, $id)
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
                    throw new LogicException(__("exceptions.tracking-required"));
                }

                $existCheck = ReturnPlanEntryBox::query()
                    ->whereHas('entry', function ($query) {
                        $query->where('state', '!=', 'draft');
                    })
                    ->where('trackingNumber', $tracking)
                    ->first();

                if ($existCheck) {
                    throw new LogicException('Tracking: ' . $tracking . ' 已存在');
                }
            }
            $entry->runEvent('confirm');
        });
    }

    public function show($id)
    {
        $entry = $this->findResourceById($id, 'boxes');
        if (empty($entry)) {
            throw new LogicException('退仓详情未找到或无权访问');
        }
        return $this->response($entry);
    }
}
