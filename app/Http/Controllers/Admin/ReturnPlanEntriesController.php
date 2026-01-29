<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/20
 * Time: 上午2:46.
 */

namespace App\Http\Controllers\Admin;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\OrderItem\PutAwayShelvesRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\DestroyRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\ListRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\PrintLabelRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\SearchBoxRequest;
use App\Http\Requests\Admin\ReturnPlanEntryController\ShowBoxRequest;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Jobs\Kafka\AdminImagesToPdf;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnPlanEntriesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Return\ReturnPlanEntryWriter;
use App\Services\Business\BackendTask\BTaskAdminImagesToPdf;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use App\Services\Global\SnowflakeService;
use App\Services\Global\Validation\WarehouseAcl;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// @codingStandardsIgnoreStart
class ReturnPlanEntriesController extends BaseController
{
    /**
     * @throws LogicException
     * @throws ValidationException
     */
    public function list(ListRequest $request)
    {
        $this->validate($request, [
            'queryUserId' => [
                'nullable',
                'integer',
            ],
        ]);
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('state');
        $queryDateRange = $request->input('queryDateRange');
        $multiOrderIdOrTrackingNo = $request->input('multiOrderIdOrTrackingNo');
        $sku = $request->input('SKU');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);
        $ordersQuery = ReturnPlanEntry::query()
            ->orderBy('created_at', 'desc')
            ->excludeImporting();

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($multiOrderIdOrTrackingNo) {
            $multiOrderIdOrTrackingNo = \explode(',', $multiOrderIdOrTrackingNo);
            $ordersQuery->where(function (Builder $query) use ($multiOrderIdOrTrackingNo) {
                $query->whereHas('boxes', function (Builder $_query) use ($multiOrderIdOrTrackingNo) {
                    return $_query->whereIn('trackingNumber', $multiOrderIdOrTrackingNo);
                })
                    ->orWhereIn('entryId', $multiOrderIdOrTrackingNo);
            });
        }

        if ($sku) {
            $ordersQuery->whereHas('items', function (Builder $query) use ($sku) {
                $query->whereHas('commodity', function (Builder $_query) use ($sku) {
                    $_query->where('SKU', $sku)->orWhere('barCode', $sku);
                });
            });
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == ReturnPlanEntry::SHOW_STATE_DELETED) {
                $ordersQuery->withTrashed()->whereNotNull('deleted_at');
            } else {
                $ordersQuery->where('state', $queryState);
            }
        }

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve($request, ['multiOrderIdOrTrackingNo'], ['SKU']);

        if ($shouldApply && $indexFrom && $indexTo) {
            $ordersQuery->whereBetween('created_at', [$indexFrom, $indexTo]);
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if (!empty($exportFrom) && !empty($exportTo)) {
                $ordersQuery->whereBetween('created_at', [$exportFrom, $exportTo]);
            }
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }
            //创建任务
            $user = Auth::guard('admin')->user();
            $list = $ordersQuery->with('warehouse')->get();
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $dataRedis['list'] = (new ReturnPlanEntryWriter(
                $list,
                ReturnPlanEntriesHostExcelWriter::getExcelName($queryUserId ?: $user->id, $warehouse->code)
            ))->toDataArray();
            try {
                $makeData = ReturnPlanEntriesHostExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'queryUserId' => $queryUserId,
                            'queryState' => $queryState,
                            'queryDateRange' => $queryDateRange,
                            'multiOrderIdOrTrackingNo' => $multiOrderIdOrTrackingNo,
                            'warehouseId' => $warehouseId,
                            'ids' => $ids,
                        ],
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = ReturnPlanEntriesHostExcelWriter::getExcelName(
                    $queryUserId ?: $user->id,
                    $warehouse->code
                );
                $res = (new AsyncTaskService())
                    ->redisLPush(ReturnPlanEntriesHostExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    ReturnPlanEntriesHostExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
            }
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    public function search(SearchBoxRequest $request)
    {
        // 原始 tracking
        $tracking = $request->input('query1');
        $formatedTrackings = Helper::formatTracking($tracking);

        // 若所有条件都不匹配，则验证失败
        if (!$formatedTrackings['result']) {
            throw new LogicException(Helper::trans('geometry-externally.upload-post.tracking-invalid'), 422);
        }

        // 扫描进来的原始Tracking
        $query1 = $formatedTrackings['originalTrackingNo'];
        // 使用tracking规范自动调整的Tracking
        $query2 = $formatedTrackings['formatedTrackingNo'];
        $query3 = $formatedTrackings['extra'] ?? '';

        if (strlen($query1) >= 34 && strlen($query3) < 1) {
            return $this->response([], Helper::trans("return-plan-entry.search-box.query3-required"), 422);
        }

        $box = ReturnPlanEntryBox::with([
            'entry',
            'items.commodity'
        ])
            ->whereHas('entry')
            ->where(function ($query) use ($query1, $query2, $query3) {
                $query->where('trackingNumber', $query1)
                    ->orWhere('trackingNumber', $query2);
                if (strlen($query1) >= 34 && strlen($query3) >= 1) {
                    $query->orWhere('trackingNumber', $query3);
                }
            })
            ->first();

        if (!$box) {
            return $this->response();
        }

        // box所属退仓入库单是否属于当前仓库
        WarehouseAcl::validateOrderWarehouseOwnership($box->entry->warehouse_id);
        $warehouseId = Commodity::currentWarehouse();
        if ($warehouseId != $box->entry->warehouse_id) {
            return $this->response([], Helper::trans('return-plan-entries.search.warehouse-mismatch', [
                'warehouse' => $box->entry->warehouse_id,
                'current' => $warehouseId
            ]), 422);
        }
        return $this->response($box);
    }

    public function putAwayBatchShelves(PutAwayShelvesRequest $request)
    {
        $requestData = $request->all();
        $service = PutAwayService::getService('return_plan_batch_put_away', $requestData);
        $res = $service->handle();

        return $this->response($res);
    }

    public function putAwayShelves(PutAwayShelvesRequest $request)
    {
        $requestData = $request->all();
        $service = PutAwayService::getService('return_plan_put_away', $requestData);

        $res = $service->handle();

        return $this->response($res);
    }

    public function showBox($boxId, ShowBoxRequest $request)
    {
        $box = ReturnPlanEntryBox::query()
            ->with('items.commodity')
            ->find($boxId);

        if (empty($box)) {
            throw new LogicException(Helper::trans('return-plan-entries.show-box.not-found'));
        }

        return $this->response($box);
    }

    public function destroy($id, DestroyRequest $request)
    {
        $entry = ReturnPlanEntry::query()->find($id);

        if ($entry->state != ReturnPlanEntry::STATE_CHECKED) {
            foreach ($entry->boxes as $box) {
                foreach ($box->items as $item) {
                    $item->delete();
                }
                $box->delete();
            }
            $entry->delete();

            return $this->response([], Helper::trans('return-plan-entries.destroy.delete-success'));
        } else {
            return $this->response([], Helper::trans('return-plan-entries.destroy.already-checked'), 400);
        }
    }

    public function printLabel($id, $type, PrintLabelRequest $request)
    {
        $imageUrls = [];
        $ordreId = null;
        if ($type == 1) {
            /** @var ReturnPlanEntry $order */
            $order = ReturnPlanEntry::find($id);
            $boxes = $order->boxes;
            foreach ($boxes as $box) {
                $imageUrls = array_merge($imageUrls, $order->getSortImage($box));
            }
            $ordreId = $order->id;
        } else {
            $box = WarehouseStorageBox::where('tracking_no', $id)->first();
            $imageUrls = $box->entryBox->entry->getSortImage($box, true);
            $ordreId = $box->entryBox->entry->id;
        }

        $logIDs = json_encode($imageUrls);
        Helper::writeLog('kafka_outbound_label_to_pdf', 'returnPlanEntry printLabel ' . $logIDs . ' | start');

        // 生成任务指纹
        $taskHash = hash('sha256', BTaskAdminImagesToPdf::TYPE . $ordreId);

        // 检查重复任务
        $task = BackendTask::whereJsonContains('params', ['taskHash' => $taskHash])->first();

        //由host选择强制重试 | 如果任务一直卡在300那就不会重新创建一个新的任务 | 直到任务超时结束才会触发重试
        if ($task && $task->status == BackendTask::STATUS_ENDED && $request->input('retry') == $task->id) {
            Helper::writeLog('kafka_outbound_label_to_pdf', 'returnPlanEntry printLabel ' . $logIDs . ' | force retried by host , task id : ' . $task->id);
            $task->delete();
            $task = null;
        }

        if ($task) {
            return $this->response(['task' => $task, 'error' => '']);
        }

        $error = '';
        try {
            // 创建后台任务
            BTaskAdminImagesToPdf::makeNew(
                $imageUrls,
                auth('admin')->user(),
                [
                    'taskHash' => $taskHash,
                    'concurrency' => BTaskAdminImagesToPdf::$concurrency
                ]
            )->trySaveTaskStarted();

            // 分发Kafka消息
            AdminImagesToPdf::dispatch([
                'taskHash' => $taskHash,
                'taskType' => BTaskAdminImagesToPdf::TYPE,
                'apiType' => 'pdf-merge',
                'fileUrls' => $imageUrls,
            ]);

            Helper::writeLog('kafka_outbound_label_to_pdf', 'returnPlanEntry printLabel ' . $logIDs . ' | dispatched');
        } catch (\Exception $e) {
            Helper::writeLog('kafka_outbound_label_to_pdf', 'returnPlanEntry printLabel ' . $logIDs . ' | error: ' . $e->getMessage());
            $error = $e->getMessage();
        }

        return $this->response(['task' => null, 'error' => $error]);
    }
}
// @codingStandardsIgnoreEnd
