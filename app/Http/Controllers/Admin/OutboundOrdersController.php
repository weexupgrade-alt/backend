<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\OutboundOrdersController\ChangeShippingChannelRequest;
use App\Http\Requests\Admin\OutboundOrdersController\EditRequest;
use App\Http\Requests\Admin\OutboundOrdersController\IndexRequest;
use App\Http\Requests\Admin\OutboundOrdersController\SearchRequest;
use App\Http\Requests\Admin\OutboundOrdersController\ShowRequest;
use App\Http\Requests\Admin\OutboundOrders\ParcelImgArchiveRequest;
use App\MessageHelper;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkWarehouseCommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\OutboundOrdersExcelWriter;
use App\Services\BackendTask\BTaskAdminOutboundOrdersDelete;
use App\Services\ExcelWriter\OutboundOrderWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OutboundOrdersController extends BaseController
{
    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    public function search(SearchRequest $request)
    {
        // 扫描进来的原始orderID或Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');
        $query3 = $request->input('query3');

        if (strlen($query1) < 1 || strlen($query2) < 1) {
            return $this->response([], 'tracking不能为空', 422);
        }
        //$query1长度大于34的时候$query3必填
        if (strlen($query1) >= 34 && strlen($query3) < 1) {
            return $this->response([], 'query3不能为空', 422);
        }

        $order = OutboundOrder::decideTrashed()
            ->with('items.commodity')
            ->with('items.commodity.commodityPlan')
            ->where('orderId', $query1)
            ->orWhere('tracking_no', $query1)
            ->orWhere('orderId', $query2)
            ->orWhere('tracking_no', $query2);

        if (strlen($query1) >= 34 && strlen($query3) >= 1) {
            $order->orWhere('orderId', $query3)
                ->orWhere('tracking_no', $query3);
        }
        $order = $order->first();

        if (!$order) {
            return $this->response([], '未找到订单记录', 404);
        }

        if (is_null($request->input('skip-state-check')) && !$order->isState(OutboundOrder::STATE_SORTED)) {
            $humanState = $order->humanState();
            return $this->response([], '订单状态不正确，该订单状态为：' . $humanState, 422);
        }

        // PAC_SS 渠道,未填写价格不允许执行扣费
        if ('PAC_SS' == $order->shipping_channel_key && !$order->getRawOriginal('price_table')) {
            throw new LogicException("订单：" . $order->orderId . ' 为 PAC_SS 渠道，未添加费用，不能扫描出库。');
        }

        if ($request->input('source-from') == 'return-order-claim' && !$order->user->can_claim) {
            return $this->response([], __("exceptions.unactivated-return-order-service"), 422);
        }

        $data = $order->toArray();

        $newItems = [];

        foreach ($data['items'] as $item) {
            // 追溯合并前的 SKU
            $item['commodity']['old_barCode'] = null;
            $item['commodity']['old_SKU'] = null;
            if (!empty($plan = $item['commodity']['commodity_plan'])) {
                $item['commodity']['old_barCode'] = $plan['from_barCode'];
                $item['commodity']['old_SKU'] = $plan['from_SKU'];
                unset($plan, $item['commodity']['commodity_plan']);
            }

            $exists = false;

            foreach ($newItems as $key => $newItem) {
                // 存在一样的商品 需要合并
                if ($newItem['commodity_id'] == $item['commodity_id']) {
                    $newItems[$key]['count'] += $item['count'];
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $newItems[] = $item;
            }
        }

        $data['items'] = $newItems;
        return $this->response($data);
    }

    public function edit($id, EditRequest $request)
    {
        $order = OutboundOrder::withTrashed()->where('id', $id)->with(['items.commodity', 'shipTo'])->first();

        return $this->response($order);
    }

    public function show($id, ShowRequest $request)
    {
        $order = OutboundOrder::withTrashed()->with(['items.commodity','shipTo'])->find($id);
        $order->getSortDetail();
        return $this->response($order->appendShowAttribute());
    }

    protected function dealCommonQueries(Request $request, bool $isQueryWarehouse)
    {
        $queryMultiOrderId = $request->input('queryMultiOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('queryState');
        $queryChannel = $request->input('queryChannel');
        $queryShopName = $request->input('queryShopName');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryDateRange = $request->input('queryDateRange');
        $queryRefNo = $request->input('queryRefNo');
        $queryTrackingStatus = $request->input('queryTrackingStatus', null);
        $SKU = $request->input('SKU');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $isOutOfStock = $request->input('isOutOfStock', null);
        if (is_numeric($isOutOfStock) && $isOutOfStock == 1) {
            $isOutOfStock = true;
        } elseif (is_numeric($isOutOfStock) && $isOutOfStock == 0) {
            $isOutOfStock = false;
        }

        $ordersQuery = OutboundOrder::query()
            ->orderBy('deleted_at', 'desc')
            ->orderBy('created_at', 'desc');

        if ($isQueryWarehouse) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($SKU) {
            $querySkus = explode(',', $SKU);

            if (count($querySkus) > 1) {
                $commodities = Commodity::query()->select(['id'])
                    ->whereIn('SKU', $querySkus)
                    ->orWhereIn('barCode', $querySkus)->get();
            } else {
                $qSku = array_pop($querySkus);
                $commodities = Commodity::query()->select(['id'])
                    ->where('SKU', 'like', '%' . $qSku . '%')
                    ->orWhere('barCode', 'like', '%' . $qSku . '%')->get();
            }
            if ($commodities->isNotEmpty()) {
                $commodityIds = $commodities->pluck("id");
                $ordersQuery->whereHas('items', function ($query) use ($commodityIds) {
                    $query->whereIn('commodity_id', $commodityIds);
                });
            }
        }

        if ($queryMultiOrderId) {
            $queryOrderIds = explode(',', $queryMultiOrderId);

            if (count($queryOrderIds) > 1) {
                $ordersQuery->where(function ($_query) use ($queryOrderIds) {
                    $_query->byMultiTrackings($queryOrderIds)->orWhereIn('erp_order_id', $queryOrderIds);
                });
            } else {
                $qOrderId = array_pop($queryOrderIds);
                $ordersQuery->where(function ($_query) use ($qOrderId) {
                    $_query->byTracking($qOrderId)->orWhere('erp_order_id', $qOrderId);
                });
            }
        }

        if ($queryShopName) {
            $ordersQuery->where('shop_name', 'like', '%' . $queryShopName . '%');
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == 'deleted') {
                $ordersQuery->onlyTrashed();
            } else {
                $ordersQuery->where('state', $queryState);
            }
        } else {
            $ordersQuery->withTrashed();
        }

        if ($queryChannel) {
            $ordersQuery->where('shipping_channel_key', $queryChannel);
        }

        if ($queryIsMultiOrder != null) {
            $ordersQuery->where('item_count', $queryIsMultiOrder == 'true' ? '>' : '=', 1);
        }

        if ($queryRefNo) {
            $ordersQuery->where('ref_no', $queryRefNo);
        }

        if ($queryTrackingStatus) {
            $ordersQuery->where('state', 'finished')
                ->where('delivery_info', $queryTrackingStatus);
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        if (true === $isOutOfStock) {
            $ordersQuery->where('stock_sufficiency', false);
        } elseif (false === $isOutOfStock) {
            $ordersQuery->where('stock_sufficiency', true);
        }

        $returnParams = [];
        return [$ordersQuery, $returnParams];
    }

    public function index(IndexRequest $request)
    {
        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);
        $queryState = $request->input('queryState');

        $isQueryWarehouse = false;

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $isQueryWarehouse = true;
        }

        list($ordersQuery, $qParams) = $this->dealCommonQueries($request, $isQueryWarehouse);

        $ordersQuery->with(['items.commodity','shipTo']);

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }
            //创建任务
            $user = Auth::guard('admin')->user();
            $dataRedis['list'] = (new OutboundOrderWriter($ordersQuery->with('warehouse')
                ->get(), OutboundOrdersExcelWriter::$name, 'deleted' == $queryState))->toDataArray();
            try {
                $makeData = OutboundOrdersExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash'    => [
                            'queryMultiOrderId'   => $request->input('queryMultiOrderId'),
                            'queryUserId'         => $request->input('queryUserId'),
                            'queryState'          => $request->input('queryState'),
                            'queryChannel'        => $request->input('queryChannel'),
                            'queryShopName'       => $request->input('queryShopName'),
                            'queryIsMultiOrder'   => $request->input('queryIsMultiOrder'),
                            'queryDateRange'      => $request->input('queryDateRange'),
                            'queryRefNo'          => $request->input('queryRefNo'),
                            'queryTrackingStatus' => $request->input('queryTrackingStatus', null),
                            'SKU'                 => $request->input('SKU'),
                        ],
                        'concurrency' => OutboundOrdersExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = OutboundOrdersExcelWriter::$name;
                $dataRedis['deleted'] = (bool)$queryState;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(OutboundOrdersExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    OutboundOrdersExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException($e->getMessage());
            }
        }

        $pagination = $this->paginate(
            $ordersQuery,
            request('page', 1),
            request('perPage', 20),
            [
                'fule_rate', 'service_charge_rate',
                'price_table', 'prices_table', 'has_volume_weight', 'label_image_url'
            ]
        );

        return $this->response($pagination);
    }


    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //如果没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        $currentState = $request->input('queryState');
        if (!$currentState || !in_array($currentState, OutboundOrder::adminCanDeleteStates())) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, BTaskAdminOutboundOrdersDelete::class);
        }
    }

    /**
     * @param Request $request
     * @param $serviceClass
     * @return \Illuminate\Http\JsonResponse
     */
    protected function spreadBatchCommonDeal(Request $request, $serviceClass)
    {
        $preCheck = $request->input('preCheck', true);
        $search = $request->all();  //目前仅仅是为了记录在task中，和实际搜索无关。
        $isQueryWarehouse = true;
        list($query, $qParams) = $this->dealCommonQueries($request, $isQueryWarehouse);
        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //预检，只是返回可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
            }
        } else { //放入后台异步任务执行
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, $this->currentUser(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    public function changeShippingChannel(ChangeShippingChannelRequest $request)
    {
        $orderId = $request->input('orderId');
        $commit = $request->input('commit');

        $order = null;
        $flushMessage = null;

        if ($commit) {
            if (0 === strpos($orderId, '420')) {
                $orderId = substr($orderId, 9);
            }

            $order = OutboundOrder::with('items')
                ->where(function ($query) use ($orderId) {
                    return $query->where('orderId', $orderId)
                        ->orWhere('tracking_no', $orderId);
                })
                ->first();

            if (!$order) {
                return $this->response([], '未查找到相应订单, 请核对订单号', 404);
            }
        }

        return $this->response(compact(
            'orderId',
            'flushMessage',
            'order'
        ));
    }

    public function changeOrderShippingChannel($id, Request $request)
    {
        $order = OutboundOrder::find($id);
        $newChannelKey = $request->input('newChannelKey');

        if (!$order) {
            return $this->response([], '未查找到订单', 404);
        }

        try {
            $order->changeShippingChannel($newChannelKey);
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }

        MessageHelper::notifyShippingChannelChanged(
            $order->user_id,
            $order->orderId,
            $order->tracking_no,
            $order->warehouse_id
        );
        return $this->response();
    }

    public function destroy($id)
    {
        /** @var Outboundorder $order */
        $order = OutboundOrder::find($id);
        if ($order) { /** @phpstan-ignore-line */
            if ($order->adminCanDelete()) {
                DB::transaction(function () use ($order) {
                    $order->delete();

                    // 有对应的作业，则把作业更新为已分拣
                    if (
                        $robotOrderJob = RobotOrderJob::query()
                            ->whereHas('tasks', function (Builder $query) use ($order) {
                                $query->where('orderable_id', $order->id)
                                    ->where('orderable_type', OutboundOrder::class);
                            })
                            ->orderByDesc('created_at')
                            ->first()
                    ) {
                        $robotOrderJob->state = RobotORderJob::STATE_DESTROYED;
                        $robotOrderJob->save();

                        // 检查对应机器人拣货批次的完成情况
                        $robotOrderJob->batchOutboundOrder->checkIsRobotCompleted();
                    }
                });
            } else {
                throw new LogicException('该订单目前状态已无法删除，请联系至美通。');
            }
        }
        return $this->response();
    }

    /**
     * 手动完成分拣
     * @param mixed $id
     * @return JsonResponse
     * @throws LogicException
     * @throws BindingResolutionException
     */
    public function finishSort($id)
    {
        /** @var Outboundorder $order */
        $order = OutboundOrder::find($id);

        if (!$order) { /** @phpstan-ignore-line */
            throw new LogicException('订单已作废，不能完成分拣');
        }

        if ($order->hasSorted()) {
            throw new LogicException('该订单已完成分拣，请勿重复操作');
        }

        DB::transaction(function () use ($order) {
            $order->runEvent('finish_sort');

            // 有对应的作业，则把作业更新为已分拣
            if (
                $robotOrderJob = RobotOrderJob::query()
                    ->whereHas('tasks', function (Builder $query) use ($order) {
                        $query->where('orderable_id', $order->id)
                            ->where('orderable_type', OutboundOrder::class);
                    })
                    ->orderByDesc('created_at')
                    ->first()
            ) {
                $robotOrderJob->state = RobotORderJob::STATE_MANUAL_SORTED;
                $robotOrderJob->save();

                // 检查对应机器人拣货批次的完成情况
                $robotOrderJob->batchOutboundOrder->checkIsRobotCompleted();
            }
        });

        return $this->response();
    }

    /**
     * 包裹照、尺寸照片、尺寸数据存档
     * @param ParcelImgArchiveRequest $request
     * @return JsonResponse
     * @throws BindingResolutionException
     */
    public function parcelImgArchive(ParcelImgArchiveRequest $request)
    {
        $data = $request->all();

        DB::transaction(function () use ($data) {
            /** @var OutboundOrder $outboundOrder */
            $outboundOrder = $data['outboundOrder'];
            $outboundOrder->dimension_info = [
                'length'            => $data['length'],
                'width'             => $data['width'],
                'height'            => $data['height'],
                'unit'              => $data['unit'],
                'dimensionImageSrc' => $data['dimensionImageSrc'],
                'parcelImageSrc'    => $data['parcelImageSrc'],
            ];
            $outboundOrder->save();
        });
        return $this->response();
    }
}
