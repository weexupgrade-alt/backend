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
use App\InventoryLog;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnOrderExcelWriter;
use App\Services\AsyncTask\ExcelWriter\Service\Return\ReturnOrderWriter;
use App\Services\Internal\Notify\Feishu;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class ReturnOrdersController extends BaseController
{
    public function putAway(PutAwayRequest $request)
    {
        // 扫描进来的原始orderID或Tracking
        $queryOrderId1 = $request->input('queryOrderId1');
        // 使用tracking规范自动调整的Tracking
        $queryOrderId2 = $request->input('queryOrderId2');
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
                $items = $order->items;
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
        // 精准查询移除时间限制
        $removeTime = false;

        $orders_query = ReturnOrder::query()->withTrashed()
            ->where('warehouse_id', $warehouseId)
            ->orderBy('deleted_at', 'desc')
            ->orderBy('id', 'desc');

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
            // 根据用户id查找，属于精确查找，不用限制时间了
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
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $orders_query->whereBetween('created_at', [$from, $to]);
            $removeTime = true;
        }

        if ($reference) {
            $orders_query->where('ref_no', $reference);
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if ($ids) {
                $orders_query->whereIn('id', explode(',', $ids));
            }
            /**
             * 在这里做下查询限制：如果用户提交条件没有关于时间的筛选，那么默认查询最近3个月的单，
             * 如果用户提交的有时间筛选，那么判断时间是否大于3个月，如果超过3个月则给个提示，不能超过3个月。
             * 此功能前端暂时没有关于时间的筛选，直接查询最近三个月的数据进行导出
             */
            if (!$removeTime) {
                $orders_query->where('created_at', '<', now())
                    ->where('created_at', '>', now()->startOfDay()->subMonths(3));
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
                throw new LogicException($e->getMessage());
            }
        }
        $orders = $orders_query->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    public function show($id, ShowRequest $request)
    {
        $order = ReturnOrder::withTrashed()->with(['items.commodity', 'shipFrom'])->find($id);
        return $this->response($order->toArray());
    }

    /**
     * @deprecated  暂时废弃，从小包储位3.0 开始都没有启用，后续启用根据当时情况在做修改
     */
    public function claim(Request $request)
    {
        Helper::deprecatedLog('return_orders_claim');
        Validator::make(
            $request->all(),
            StorageManager::validateShelvesArray(),
            StorageManager::validateShelvesErrorMessageArray()
        )->validate();
        $id = $request->input('id');
        $shelvesData = $request->input('shelves_data');

        $order = OutboundOrder::query()->find($id);
        $warehouseId = $order->warehouse_id;

        if (!$order->user->can_claim) {
            return $this->response([], __("exceptions.unactivated-return-order-service"), 422);
        }

        $res = [];

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->toArray();
        $storageManager = new StorageManager();
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        \DB::transaction(function () use (
            $order,
            $storageNumberList,
            $storageManager,
            $shelvesData,
            $warehouseId,
            &$res
        ) {
            try {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehouseStorage::tryHoldJudge($shelvesData, $warehouseId);
                // 储位排他锁
                $storageManager->exclusiveBatchStorageLock(
                    StorageManager::SOURCE_TYPE_RETURN_PLAN,
                    $order->id,
                    OutboundOrder::class,
                    \auth()->id(),
                    $warehouseId,
                    $shelvesData
                );

                $transferCount = 0;
                foreach ($shelvesData as $data) {
                    $storageArea = $data['storage_area'];
                    $maxcount = $data['maxcount'];
                    $containerId = $data['container_id'];
                    $commodityId = $data['commodity_id'];
                    $commodityId = $data['commodity_id'];

                    $commodity = Commodity::query()
                        ->find($commodityId);
                    if (!isset($commodity)) {
                        throw new LogicException($commodityId . '，商品不存在');
                    }
                    $transferCount += $commodity->transferCount = $data['count'];

                    $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_CLAIM);
                    $manager->setExternalData(['warehouse_id' => $order->warehouse_id]);
                    $manager->setMeta($order->orderId);
                    $manager->setStorageArea($storageArea); // 设置区域
                    $manager->setMaxcount($maxcount);  // 最大发货数量
                    $manager->setContainerId($containerId);  // 储位编号
                    $manager->doInventory();
                    $res[$commodity->id] = $manager->result;
                }

                // 解除储位锁定
                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $warehouseId,
                    StorageManager::SOURCE_TYPE_RETURN_PLAN
                );

                // 指定使用退件订单类型的扣费
                $order->chargeOrderType = OutboundOrder::TYPE_RETURN_ORDER;
                $order->transferCount = $transferCount;
                $chargeManager = $order->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id]);
                $chargeManager->doCharge();
            } catch (\Throwable $e) {
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $warehouseId,
                    StorageManager::SOURCE_TYPE_RETURN_PLAN
                );
                // 记录下系统级异常错误信息
                if ($e instanceof Exception) {
                    Helper::writeLog(
                        'warehouse_3_0_error_info',
                        json_encode(['退件上架异常', $e->getMessage(), $e->getTraceAsString()])
                    );
                }
                throw $e;
            }
        });

        return $this->response($res);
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
