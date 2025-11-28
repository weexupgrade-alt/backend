<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\ReturnOrdersController\IndexRequest;
use App\Http\Requests\Admin\ReturnOrdersController\PutAwayRequest;
use App\Http\Requests\Admin\ReturnOrdersController\ShowRequest;
use App\InboundOrderStocktake;
use App\ReturnOrder;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Return\ReturnOrderWriter;
use App\Services\Global\SnowflakeService;
use App\Services\Global\Validation\WarehouseAcl;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;

class ReturnOrdersController extends BaseController
{
    public function putAway(PutAwayRequest $request)
    {
        // 原始 tracking
        $tracking = $request->input('queryOrderId1');
        $formatedTrackings = Helper::formatTracking($tracking);

        // 若所有条件都不匹配，则验证失败
        if (!$formatedTrackings['result']) {
            throw new LogicException(Helper::trans('geometry-externally.upload-post.tracking-invalid'), 422);
        }

        // 扫描进来的原始orderID或Tracking
        $queryOrderId1 = $formatedTrackings['originalTrackingNo'];
        // 使用tracking规范自动调整的Tracking
        $queryOrderId2 = $formatedTrackings['formatedTrackingNo'];
        $commit = $request->input('commit');

        $items = [];

        if ($commit && $queryOrderId1) {
            $order = ReturnOrder::with('items.commodity')->with('items.orderable')
                ->where('orderId', $queryOrderId1)
                ->orWhere('tracking_no', $queryOrderId1)
                ->orWhere('orderId', $queryOrderId2)
                ->orWhere('tracking_no', $queryOrderId2)
                ->first();
            if ($order) {
                // 检查订单所在仓库与当前登录仓库是否一致
                WarehouseAcl::validateOrderWarehouseOwnership($order->warehouse_id);

                $items = $order->items;
                //显性显示出stocktake
                $items->append('stocktake');
                $items->each(function ($item) {
                    $item->orderable->items->each(function ($item) {
                        $item->append('stocktake');
                    });
                });
            }
            return $this->response($items);
        }

        return $this->response(compact('queryOrderId1', 'items'));
    }

    /**
     * @throws LogicException
     */
    public function index(IndexRequest $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('state');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $queryDateRange = $request->input('queryDateRange');
        $ids = $request->input('ids', null);
        $reference = $request->input('reference');
        $sku = $request->input('SKU');
        // 精准查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $orders_query = ReturnOrder::query()->withTrashed()
            ->where('warehouse_id', $warehouseId)
            ->orderBy('deleted_at', 'desc')
            ->orderBy('id', 'desc');

        $orders_query->with(['items.commodity', 'shipFrom']);

        if ($queryOrderId) {
            $queryOrderIds = explode(',', $queryOrderId);

            if (count($queryOrderIds) > 1) {
                $orders_query->where(function ($query) use ($queryOrderIds) {
                    $query->whereIn('orderId', $queryOrderIds)
                        ->orWhereIn('tracking_no', $queryOrderIds);
                });
            } else {
                $qOrderId = array_pop($queryOrderIds);
                $orders_query->where(function ($query) use ($qOrderId) {
                    $query->where('orderId', $qOrderId)
                        ->orWhere('tracking_no', $qOrderId);
                });
            }
            // 根据订单查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($queryUserId) {
            $orders_query->where('user_id', $queryUserId);
        }

        if ($sku) {
            $orders_query->whereHas('items', function ($query) use ($sku) {
                $query->whereHas('commodity', function ($commodityQuery) use ($sku) {
                    $commodityQuery->where('SKU', $sku);
                });
            });
            // SKU 精准查询，不限制时间
            $removeTime = true;
        }

        if ($queryState) {
            switch ($queryState) {
                case 'deleted': // 已删除
                    $orders_query->whereNotNull('deleted_at');
                    break;
                case 'stocking': // 清点中
                    $orders_query->where('state', ReturnOrder::STATE_CONFIRMED)
                        ->whereNull('deleted_at')
                        ->whereHas('items', function ($query) {
                            $query->whereHas('stockTake', function ($query2) {
                                $query2->whereIn('status', InboundOrderStocktake::getStockingStatus());
                            });
                        });
                    break;
                case 'confirmed': // 已完成要排除清点中的状态
                    $orders_query->where('state', ReturnOrder::STATE_CONFIRMED)
                        ->whereNull('deleted_at')
                        ->whereHas('items', function ($query) {
                            $query->whereDoesntHave('stockTake');
                        });
                    break;
                default: // 正常查询
                    $orders_query->where('state', $queryState)
                        ->whereNull('deleted_at');
                    break;
            }
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();
            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('return-orders.index.time-range-exceeded'));
            }
        }

        if ($reference) {
            $orders_query->where('ref_no', $reference);
        }

        // 应用时间过滤：如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $orders_query->whereBetween('created_at', [$fromDate, $toDate]);
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if ($ids) {
                $orders_query->whereIn('id', explode(',', $ids));
            }
            /** @var AdminUser $user */
            $user = Auth::guard('admin')->user();
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $data['exportName'] = ReturnOrderExcelWriter::getExcelName($queryUserId ?: $user->id, $warehouse->code);
            $data['list'] = (new ReturnOrderWriter($orders_query->with('warehouse')
                ->get(), $data['exportName']))->toDataArray();
            //创建任务
            try {
                $makeData = ReturnOrderExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash'    => [
                            'queryOrderId'   => $queryOrderId,
                            'queryUserId'    => $queryUserId,
                            'state'          => $queryState,
                            'warehouseId'    => $warehouseId,
                            'queryDateRange' => $queryDateRange,
                            'SKU'            => $sku,
                            'ids' => $ids, 'reference' => $reference, 'userId' => $user->id
                        ],
                        'concurrency' => ReturnOrderExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $data['id'] = $makeData->getModelId();
                $res = (new AsyncTaskService())
                    ->redisLPush(ReturnOrderExcelWriter::TYPE, $data);
                return $this->response([
                    'res' => $res,
                    'taskName' => $data['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    ReturnOrderExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN,
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
            }
        }
        $orders = $orders_query->paginate(request('perPage', 20));
        $orders->makeHidden(['price_table','prices_table']); /** @phpstan-ignore-line */ // 列表页不显示价格表，避免冗余请求

        return $this->response($orders);
    }

    public function show($id, ShowRequest $request)
    {
        $order = ReturnOrder::withTrashed()->with(['items.commodity', 'shipFrom'])->find($id);
        return $this->response($order->toArray());
    }

    public function destroy($id)
    {
        $order = ReturnOrder::find($id);
        if ($order) {
            $order->delete();
        }

        return $this->response();
    }
}
