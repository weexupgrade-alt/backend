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
use App\Services\Business\ReturnOrder\QueryStockTake\ReturnOrderQueryStockTakeService;
use App\Services\Global\SnowflakeService;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\Auth;

class ReturnOrdersController extends BaseController
{
    public function putAway(PutAwayRequest $request)
    {
        $service = ReturnOrderQueryStockTakeService::getService('return_order_query_stock_take', $request->all());
        $res = $service->handle();
        return $this->response($res);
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
        }

        if ($queryUserId) {
            $orders_query->where('user_id', $queryUserId);
        }

        if ($sku) {
            $orders_query->whereHas('items', function ($query) use ($sku) {
                $query->whereHas('commodity', function ($commodityQuery) use ($sku) {
                    $commodityQuery->where('SKU', $sku)->orWhere('barCode', $sku);
                });
            });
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

        if ($reference) {
            $orders_query->where('ref_no', $reference);
        }

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve($request, ['queryOrderId'], ['SKU']);

        if ($shouldApply && $indexFrom && $indexTo) {
            $orders_query->whereBetween('created_at', [$indexFrom, $indexTo]);
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if (!empty($exportFrom) && !empty($exportTo)) {
                $orders_query->whereBetween('created_at', [$exportFrom, $exportTo]);
            }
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
