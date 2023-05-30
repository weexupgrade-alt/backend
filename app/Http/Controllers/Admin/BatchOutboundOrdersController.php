<?php

namespace App\Http\Controllers\Admin;

use App\BackendTask;
use App\BatchOutboundOrder;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\OrderItem;
use App\OutboundOrder;
use App\Commodity;
use App\Helper;
use App\Services\ExcelReader\BulkOutboundOrderBillToThirdReader;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\ZFilesService;
use DB;
use App\Traits\ImagesToPdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Builder;
use App\Services\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\Services\BackendTask\BTaskAdminBatchOutboundOrderBulkPrintLabels;
use App\Jobs\Kafka\AdminBatchOutboundOrderPrintLabels;
use App\Jobs\Kafka\AdminBatchOutboundOrderBulkPrintLabels;

class BatchOutboundOrdersController extends BaseController
{
    use ImagesToPdf;


    /**
     * @param Request $request
     * 通过Kafka连接文件服务进行批量打印Labels
     */
    private function printLabelsByKafka(Request $request)
    {

        $ids = $request->input('ids');

        $logIDs = json_encode($ids);

        Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | start');

        if (empty($ids)) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | exited with an error : no ids found');
            throw new LogicException('no ids found');
        }

        $orders = OutboundOrder::with([
            'items',
            'items.commodity',
            'items.commodity.warehouseStorage' => function ($query) {
                $query->orderBy('warehouse_id', 'desc');
            }
        ])->whereIn('batch_id', $ids)->get();

        if ($orders->count() == 0) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | exited with an error : no orders found');
            throw new LogicException('no orders found');
        }

        $orders = $orders->sortBy('sortIndex');

        //把批次ID拼接字符串并进行SHA-256加密，用来做唯一性校验
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', $ids));
        Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $task = $baskendTaskQuery->first();

        //由host选择强制重试
        if ($task && $task->status == BackendTask::STATUS_ENDED && $request->input('retry') == $task->id) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | force retried by host , task id : ' . $task->id);
            $task->delete();
            $task = null;
        }

        if ($task) {
            //任务已经存在，显示任务进度和结果
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | data : ' . $task);
            $html = view('admin.batch-outbound-orders.print-labels-v2', ['task' => $task]);
            return response($html);
        }

        $imageUrls = $orders->map(function ($order) {
            return $order->sort_image_urls;
        })->flatten()->all();

        if (empty($imageUrls)) {
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | exited with an error : no image urls found');
            throw new LogicException('no image urls found');
        }

        Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | image urls: ' . json_encode($imageUrls));
        //创建右上角任务
        $user = \Auth::guard('admin')->user();

        $error = '';
        try {
            BTaskAdminBatchOutboundOrderPrintLabels::makeNew(
                $ids,
                $user,
                [
                    'taskHash' => $taskHash,
                    'concurrency' => BTaskAdminBatchOutboundOrderPrintLabels::$concurrency
                ]
            );
            //生产消息提交给Kafka
            $message = array();
            $message['taskHash'] = $taskHash;
            $message['taskType'] = BTaskAdminBatchOutboundOrderPrintLabels::TYPE;
            $message['apiType'] = 'pdf-merge';
            $message['ids'] = $ids;
            $message['fileUrls'] = $imageUrls;

            AdminBatchOutboundOrderPrintLabels::dispatch($message);
            Helper::writeLog('kafka_batch_print_labels', $logIDs . ' | disptached with message : ' . json_encode($message));
        } catch (LogicException $e) {
            $error = $e->getMessage();
        }
        $html = view('admin.batch-outbound-orders.print-labels-v2', ['task' => null, 'error' => $error]);

        return response($html);
    }



    /**
     * @param Request $request
     * @return void|\Illuminate\Contracts\Foundation\Application|\Illuminate\Http\RedirectResponse|\Illuminate\Routing\Redirector
     * @throws LogicException
     * 打印标签
     */
    public function printLabels(Request $request)
    {
        if (env('KAFKA_ENABLE', false) == true && $request->input('version') != 'old') {
            return $this->printLabelsByKafka($request);
        }

        Helper::writeLog('BatchPrintLabel', '进入到控制器-' . date('Y-m-d H:i:s'));
        $ids = $request->input('ids');

        Helper::writeLog('kafka_batch_print_labels', json_encode($ids) . ' | the host changed to old version ');

        $orders = OutboundOrder::with([
            'items',
            'items.commodity',
            'items.commodity.warehouseStorage' => function ($query) {
                $query->orderBy('warehouse_id', 'desc');
            }
        ])
            ->whereIn('batch_id', $ids)
            ->get();

        Helper::writeLog('BatchPrintLabel', '订单查询完成-' . date('Y-m-d H:i:s'));
        $orders = $orders->sortBy('sortIndex');
        Helper::writeLog('BatchPrintLabel', '订单排序完成-' . date('Y-m-d H:i:s'));

        $imageUrls = $orders->map(function ($order) {
            return $order->sort_image_urls;
        })->flatten()->all();

        Helper::writeLog('BatchPrintLabel', '图片地址处理完成-' . date('Y-m-d H:i:s'));

        if (empty($imageUrls)) {
            throw new LogicException('no labels found.');
        }

        $fileService = new ZFilesService();
        $labelLink = $fileService->batchPrintLabels($imageUrls);
        Helper::writeLog('BatchPrintLabel', '文件服务请求完成-' . date('Y-m-d H:i:s'));
        return redirect($labelLink);
    }

    public function index(Request $request)
    {
        $warehouseId = Commodity::currentWarehouse();
        $queryState = $request->input('queryState', BatchOutboundOrder::STATE_SORTING);
        $type = $request->input('type', 'outbound_order');
        $isDeleted = $request->input('isDeleted', false);
        $batchQuery = $isDeleted ? BatchOutboundOrder::onlyTrashed() : BatchOutboundOrder::withoutTrashed();
        $batchQuery = $batchQuery->where('warehouse_id', $warehouseId)->orderBy('id', 'desc');

        if ($queryState) {
            $batchQuery = $batchQuery->where('state', $queryState);
        }
        if ($type == 'outbound_order') {
            $batchQuery = $batchQuery->where('batchable_type', OutboundOrder::class);
        } else {
            $batchQuery = $batchQuery->where('batchable_type', BulkOutboundOrder::class);
        }

        $batchOrders = $batchQuery->paginate(request('perPage', 20));
        foreach ($batchOrders as $b) {
            $b->makeCachedOrderItemsCount(true);
        }
        return $this->response($batchOrders);
    }


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * 小包待分拣订单
     */
    public function create(Request $request)
    {

        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryHasPackage = $request->input('queryHasPackage');
        $queryShippingChannel = $request->input('queryShippingChannel');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $perPage     = $request->input('perPage', 20);
        $page        = $request->input('page', 1);

        $sql = "select \"orderId\",a.id,user_id,stock_sufficiency,shipping_channel_key from outbound_orders a
where deleted_at is null and a.warehouse_id= $warehouseId  and a.state= 'waiting_for_sort'";

        if ($queryIsMultiOrder == 'true') {
            $sql = "select \"orderId\",id,user_id,stock_sufficiency,shipping_channel_key from outbound_orders
where id in
(
	select orderable_id from order_items
	where orderable_type ='App\OutboundOrder' and orderable_id in (select id from outbound_orders where deleted_at is null and warehouse_id= 1  and state= 'waiting_for_sort'";
        }

        if ($queryOrderId) {
            $sql = $sql . " and \"orderId\" like '%$queryOrderId%'";
        }

        if ($queryUserId) {
            $sql = $sql . " and user_id=$queryUserId";
        }

        if ($queryShippingChannel) {
            $sql = $sql . " and shipping_channel_key='$queryShippingChannel'";
        }

        if ($queryHasPackage == 'true') {
            $sql = $sql . " and package_id!=0";
        } elseif ($queryHasPackage == 'false') {
            $sql = $sql . " and package_id=0";
        }

        $sql = $sql . " order by stock_sufficiency desc ";
        $count = ($page - 1) * $perPage;

        $pageSql = $sql . "limit $perPage OFFSET $count";
        if ($queryIsMultiOrder == 'true') {
            $pageSql = $sql .  ") group by orderable_id having count(count)>1 limit $perPage OFFSET $count)";
            $sql = $sql . ") group by orderable_id having count(count)>1 )";
        }

        $totalSql = "select count(*) as total from ($sql) as a";
        $total = DB::select($totalSql);
        if ($total) {
            $total = $total[0]->total;
        } else {
            $total = 0;
        }

        $orders = DB::select($pageSql);
        foreach ($orders as $order) {
            $order->sufficiency = false;
            if (true === $order->stock_sufficiency) {
                $order->sufficiency = true;
            }
        }
        return $this->response(["data" => ["data" => $orders, "total" => $total]]);
    }

    public function show($id)
    {
        $batchOrder = BatchOutboundOrder::find($id);
        $html = view('admin.batch-outbound-orders.show', compact('batchOrder'))->render();
        return response($html);
    }


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * 大宗待分拣订单
     */
    public function bulkWaitSort(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $type = $request->input('type'); //类型，必填
        if (!BulkOutboundOrder::isThirdStatic($type)) {
            return $this->response([], '类型错误,请传入 customer_label 或 bill_to_third', 400);
        }
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $query = BulkOutboundOrder::where('warehouse_id', $warehouseId)
            ->where('state', BulkOutboundOrder::STATE_WAITING_FOR_SORT)
            ->where('type', $type);
        if ($queryOrderId) {
            $query = $query->where('orderId', 'like', "%$queryOrderId%");
        }
        if ($queryUserId) {
            $query = $query->where('user_id', $queryUserId);
        }
        $query = $query->orderBy('stock_sufficiency', 'desc');

        $orders = $query->paginate(request('perPage', 20));
        return $this->response($orders);
    }


    /**
     * @param $id
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 分拣完成
     */
    public function finish($id)
    {
        $batchOrder = BatchOutboundOrder::find($id);

        if ($batchOrder->batchable_type == BulkOutboundOrder::class && $batchOrder->bulk_print_state != BatchOutboundOrder::BULK_PRINT_SUCCESS) {
            throw new LogicException('Label 未合成成功，不能完成批次');
        }

        $batchOrder->runEvent('finish_sort');

        return $this->response();
    }


    /**
     * @param $id
     * @return \Illuminate\Http\JsonResponse
     * 撤销分拣
     */
    public function cancel($id)
    {
        $batchOrder = BatchOutboundOrder::find($id);

        DB::transaction(function () use ($batchOrder) {
            $batchOrder->orders->each(function ($order) {
                $order->runEvent('cancel_sort');
            });

            $batchOrder->delete();
        });

        return $this->response();
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 小包的创建分拣批次
     */
    public function store(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            throw new LogicException('批次订单为空 无法创建');
        }
        $orders = OutboundOrder::whereIn('id', $ids)->get();

        DB::transaction(function () use ($orders) {
            $batch = new BatchOutboundOrder();
            $batch->batchable_type = OutboundOrder::class;
            $batch->save();

            $batch->orders()->saveMany($orders);

            $warehouseId = null;
            foreach ($orders as $order) {
                if (is_null($warehouseId)) {
                    $warehouseId = $order->warehouse_id;
                }
                if ($warehouseId !== $order->warehouse->id) {
                    throw new LogicException('批次只能从同一个仓库的订单中来创建。' . $warehouseId . ' | ' . $order->warehouse->id);
                }
                $order->runEvent('sort');
            }
            $batch->warehouse_id = $warehouseId;
            $batch->save();

            $orderShippingChannelKeys = $orders->map(function ($order) {
                return $order->shipping_channel_key;
            });

            // 自定义渠道 不能和非自定义渠道订单一起分拣
            if ($orderShippingChannelKeys->count() > 1 && $orderShippingChannelKeys->contains('PAC_SS')) {
                throw new LogicException('自定义渠道不能和非自定义渠道订单一起分拣');
            }
        });

        return $this->response();
    }


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 创建分拣批次
     */
    public function bulkStore(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            throw new LogicException('批次订单为空 无法创建');
        }
        $orders = BulkOutboundOrder::whereIn('id', $ids)->get();

        $batch = null;
        DB::transaction(function () use ($orders, &$batch) {
            $batch = new BatchOutboundOrder();
            $batch->batchable_type = BulkOutboundOrder::class;
            $batch->bulk_print_state = BatchOutboundOrder::BULK_PRINTING;
            $batch->save();

            $batch->orders()->saveMany($orders);

            $warehouseId = null;
            foreach ($orders as $order) {
                if (is_null($warehouseId)) {
                    $warehouseId = $order->warehouse_id;
                }
                if ($warehouseId !== $order->warehouse->id) {
                    throw new LogicException('批次只能从同一个仓库的订单中来创建。' . $warehouseId . ' | ' . $order->warehouse->id);
                }
                $order->runEvent('sort'); // 会检测库存是否充足
            }
            $batch->warehouse_id = $warehouseId;
            $batch->save();

            $orderShippingChannelKeys = $orders->map(function ($order) {
                return $order->shipping_channel_key;
            });

            // 自定义渠道 不能和非自定义渠道订单一起分拣
            if ($orderShippingChannelKeys->count() > 1 && $orderShippingChannelKeys->contains('PAC_SS')) {
                throw new LogicException('自定义渠道不能和非自定义渠道订单一起分拣');
            }

            $this->bulkPrintLabelsByKafka($batch->id, true);
        });

        return $this->response(['batch' => $batch]);
    }


    /**
     * 通过Kafka连接文件服务进行批量打印Labels
     */
    private function bulkPrintLabelsByKafka($batchId, $isRetry = false)
    {
        $logIDs = $batchId;

        Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | start');

        if (!$batchId) {
            Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | exited with an error : no id found');
            throw new LogicException('no id found');
        }

        $orders = BulkOutboundOrder::with([
            'items',
            'items.commodity',
            'items.commodity.warehouseStorage' => function ($query) {
                $query->orderBy('warehouse_id', 'desc');
            }
        ])->where('batch_id', $batchId)->get();

        if ($orders->count() == 0) {
            Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | exited with an error : no orders found');
            throw new LogicException('no orders found');
        }

        $orders = $orders->sortBy('sortIndex');

        //把批次ID拼接字符串并进行SHA-256加密，用来做唯一性校验
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE . $batchId);
        Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $task = $baskendTaskQuery->first();

        if ($task) {
            if ($isRetry) {
                $task->delete();
            } else {
                throw new LogicException('任务已经存在');
            }
        }

        $labelUrls = [];
        $orderLabelIndex = [];
        foreach ($orders as $order) {
            $boxNo = 1;
            foreach ($order->boxes as $box) {
                if ($box->label_image_url) {
                    $labelUrls[] = $box->label_image_url;
                    $orderLabelIndex[] = [$order->orderId, $boxNo];
                    $boxNo++;
                }
            }
        }

        if (empty($labelUrls)) {
            Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | exited with an error : no label urls found');
            throw new LogicException('no label urls found');
        }

        Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | image urls: ' . json_encode($labelUrls));
        //创建右上角任务
        $user = \Auth::guard('admin')->user();


        BTaskAdminBatchOutboundOrderBulkPrintLabels::makeNew(
            [$batchId],
            $user,
            [
                'taskHash' => $taskHash,
                'concurrency' => BTaskAdminBatchOutboundOrderBulkPrintLabels::$concurrency
            ]
        );
        //生产消息提交给Kafka
        $message = array();
        $message['taskHash'] = $taskHash;
        $message['taskType'] = BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE;
        $message['apiType'] = 'pdf-merge';
        $message['ids'] = $batchId;
        $message['fileUrls'] = $labelUrls;
        $message['orderLabelIndex'] = $orderLabelIndex;

        AdminBatchOutboundOrderBulkPrintLabels::dispatch($message);
        Helper::writeLog('kafka_batch_bulk_print_labels', $logIDs . ' | disptached with message : ' . json_encode($message));

        return true;
    }


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 创建分拣批次
     */
    public function bulkPrintState(Request $request)
    {
        $batchId = $request->input('id');

        if (!$batchId) {
            throw new LogicException('批次ID为空，无法查询', 400);
        }

        $batch = BatchOutboundOrder::find($batchId);

        if (!$batch) {
            throw new LogicException('批次不存在');
        }

        //把批次ID拼接字符串并进行SHA-256加密，用来做唯一性校验
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE . $batchId);
        Helper::writeLog('kafka_batch_bulk_print_labels', $batchId . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $task = $baskendTaskQuery->first();

        if (!$task) {
            throw new LogicException('批量打印任务不存在', 400);
        }

        if ($task->status == BackendTask::STATUS_ENDED) {
            $result = [];
            $result['status'] = 'finished';
            $result['url'] = $task->params['result']['pdf']['oss'];
            return $this->response($result);
        } else {
            if (!isset($task->params['result']['error'])) {
                $result = [];
                $result['status'] = 'printing';
                $result['progress'] = isset($task->params['progress']) ? (int)$task->params['progress']['result'] : 0;
                return $this->response($result);
            } else {
                $result = [];
                $result['status'] = 'failed';
                $result['error'] = $task->params['result']['error'];
                return $this->response($result);
            }
        }
    }

    public function printPickList($id)
    {
        $batchOutboundOrder = BatchOutboundOrder::query()->findOrFail($id);

        if (!\in_array($batchOutboundOrder->state, [BatchOutboundOrder::STATE_SORTED, BatchOutboundOrder::STATE_SORTING])) {
            throw new LogicException('状态为：' . $batchOutboundOrder->state . '，不能查看拣货单');
        }

        $orderItems = OrderItem::query()
            ->with([
                'orderable',
                'commodity'
            ])
            ->whereHasMorph('orderable', [OutboundOrder::class], function (Builder $query) use ($id) {
                $query->where('batch_id', $id);
            })
            ->orderBy('commodity_id', 'desc')
            ->get();


        $pickLists = [];
        foreach ($orderItems as $orderItem) {
            if (isset($pickLists[$orderItem->commodity_id]['count'])) {
                $pickLists[$orderItem->commodity_id]['count'] += $orderItem->count;
            } else {
                $pickLists[$orderItem->commodity_id]['barCode'] = $orderItem->commodity->barCode;
                $pickLists[$orderItem->commodity_id]['count'] = $orderItem->count;
                $pickLists[$orderItem->commodity_id]['storageContainerId'] = $orderItem->commodity->storageByWarehouse($orderItem->orderable->warehouse_id)->container_id ?? null;
                $pickLists[$orderItem->commodity_id]['totalCount'] = $orderItem->commodity->totalCountByWarehouse($orderItem->orderable->warehouse_id);
            }
        }

        $html = view(
            'admin.batch-outbound-orders.pick-list',
            [
                'pickLists' => $pickLists,
                'id' => $id
            ]
        )->render();
        return response($html);
    }

    /**
     * 大宗打印标签
     */
    public function bulkPrintLabels(Request $request)
    {
        $ids = $request->input('ids');
        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE . $ids[0]);

        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $task = $baskendTaskQuery->first();

        if (!$task) {
            throw new LogicException('批量打印任务不存在', 400);
            //$this->bulkPrintLabelsByKafka($request->input('ids')[0], true);
        }

        if (!isset($task->params['result']['pdf']['oss'])) {
            throw new LogicException('label不存在', 400);
        }

        return redirect($task->params['result']['pdf']['oss']);


        // $batch_ids = $request->input('ids');
        // $orders = BulkOutboundOrder::whereIn('batch_id', $batch_ids)
        //     ->whereIn('type', BulkOutboundOrder::batchPrintStates())
        //     ->orderBy('created_at', 'asc')
        //     ->get();

        // $localFilePath = $this->bulkPrintLabelsByOrders($orders);

        // return redirect('/labels-dir/' . basename($localFilePath));
    }

    private function bulkPrintLabelsByOrders($orders)
    {
        $labelUrls = [];
        $orderByLabel = [];
        $fileKey = "";

        $printedMarkTitle = BulkOutboundOrderDeliveryBox::BULK_LABEL_PRINTED;

        $jumpedLabels = [];
        $newMarkedLabels = [];
        $currentPrintOrderId = []; //本次打印的订单id
        try {
            foreach ($orders as $order) {
                foreach ($order->boxes as $box) {
                    if ($box->label_image_url) {
                        //有些订单一定时间内不能重复打印 -> 逻辑先删掉
                        if (!in_array($order->id, $currentPrintOrderId)) {
                            $currentPrintOrderId[] = $order->id;
                        }
                        $labelUrls[] = $box->label_image_url;
                        $orderByLabel[$box->label_image_url] = $order->orderId;
                        $fileKey .= $box->label_image_url;
                    }
                }
            }

            if (!$fileKey) {
                $noLabelMsg = "No label's found to be printed. ";
                if (count($jumpedLabels) > 0) {
                    $noLabelMsg .= ' These labels is jumped because of printed before: ';
                    foreach ($jumpedLabels as $_j) {
                        $noLabelMsg .= '[' . $_j['tracking'] . '], ';
                    }
                    $noLabelMsg = rtrim(rtrim($noLabelMsg), ',');
                }
                throw new LogicException($noLabelMsg);
            }


            $fileName = md5($fileKey);
            $localFilePath = storage_path('labels') . '/' . $fileName . '.pdf';

            if (!file_exists($localFilePath)) {
                $service = new ZFilesService();
                $response = $service->generatePDF($labelUrls, $fileName);
                if (in_array($response['data']['return_type'],[
                    ZFilesService::GENERATE_PDF_DOWNLOAD_ERR,
                    ZFilesService::GENERATE_PDF_DOWNLOAD_ERR,
                ])){
                    throw new LogicException("生成文件失败：" . $response['data']['return_type']);
                }
                if (in_array($response['data']['return_type'],[
                    ZFilesService::GENERATE_PDF_FILE_ERR,
                    ZFilesService::GENERATE_PDF_GENERATE_ERR,
                ])){
                    $path = $response['data']['path'];
                    throw new LogicException("文件错误，无法生成PDF, 失败订单：" . $orderByLabel[$path] . "，失败原因：" . $response['data']['return_type'] . "，失败文件：" . $path);
                }

                $markedUrl = $response['data']['path'];

                file_put_contents($localFilePath, file_get_contents($markedUrl, false, stream_context_create([
                    "ssl" => [
                        "verify_peer" => false,
                        "verify_peer_name" => false,
                    ]
                ])));
            }
        } catch (\Exception $e) {
            foreach ($newMarkedLabels as $boxId) {
                $printedMarkKey = $printedMarkTitle . $boxId;
                Cache::forget($printedMarkKey);
            }
            throw $e;
        }
        return $localFilePath;
    }
}
