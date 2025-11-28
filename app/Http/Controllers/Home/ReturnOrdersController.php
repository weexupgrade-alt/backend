<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Home\ReturnOrdersController\EditRequest;
use App\Http\Requests\Home\ReturnOrdersController\IndexRequest;
use App\Http\Requests\Home\ReturnOrdersController\ShowRequest;
use App\InboundOrderStocktake;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnOrderReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Return\ReturnOrderClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Return\ReturnOrderWriter;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Excel;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReturnOrdersController extends BaseController
{
    protected $baseQuery;

    public function __construct()
    {
        parent::__construct();
        $this->middleware(function ($request, $next) {
            $this->baseQuery = ReturnOrder::where('user_id', $this->user->id);
            return $next($request);
        });
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    public function edit($id, EditRequest $request)
    {
        $order = $this->baseQuery->with(['items', 'shipFrom'])->find($id);

        return $this->response($order);
    }

    public function index(IndexRequest $request)
    {
        $state = $request->input('state');
        $queryOrderId = $request->input('queryOrderId');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $queryDateRange = $request->input('queryDateRange');
        $sku = $request->input('SKU');

        // 精准查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $ordersQuery = $this->baseQuery->where('warehouse_id', $warehouseId);

        if ($queryOrderId) {
            $queryOrderIds = explode(',', $queryOrderId);

            if (count($queryOrderIds) > 1) {
                $ordersQuery->where(function ($query) use ($queryOrderIds) {
                    $query->whereIn('orderId', $queryOrderIds);
                });
            } else {
                $qOrderId = array_pop($queryOrderIds);
                $ordersQuery->where(function ($query) use ($qOrderId) {
                    $query->where('orderId', $qOrderId);
                });
            }
            // 根据订单查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($sku) {
            $ordersQuery->whereHas('items', function ($query) use ($sku) {
                $query->whereHas('commodity', function ($commodityQuery) use ($sku) {
                    $commodityQuery->where('SKU', $sku);
                });
            });
            // SKU 精准查询，不限制时间
            $removeTime = true;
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

        // 应用时间过滤：如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $ordersQuery->whereBetween('created_at', [$fromDate, $toDate]);
        }

        $countQuery = clone $ordersQuery;

        $draftCountQuery = clone $countQuery;
        $draftCount = $draftCountQuery->where('state', ReturnOrder::STATE_DRAFT)->count();

        $confirmCountQuery = clone $countQuery;
        $confirmedCount = $confirmCountQuery->confirmed()->count();

        $finishedCountQuery = clone $countQuery;
        $finishedCount = $finishedCountQuery->where('state', ReturnOrder::STATE_FINISHED)->count();

        $deletedCountQuery = clone $countQuery;
        $deletedCount = $deletedCountQuery->withTrashed()->whereNotNull('deleted_at')->count();

        $stockingCountQuery = clone $countQuery;
        $stockingCount = $stockingCountQuery->where('state', ReturnOrder::STATE_CONFIRMED)
            ->whereHas('items', function ($query) {
                $query->whereHas('stockTake', function ($query2) {
                    $query2->whereIn('status', InboundOrderStocktake::getStockingStatus());
                });
            });

        if ($state) {
            switch ($state) {
                case 'deleted': // 已删除
                    $ordersQuery->withTrashed()->whereNotNull('deleted_at');
                    break;
                case 'stocking': // 清点中
                    $ordersQuery->where('state', ReturnOrder::STATE_CONFIRMED)
                        ->whereHas('items', function ($query) {
                            $query->whereHas('stockTake', function ($query2) {
                                $query2->whereIn('status', InboundOrderStocktake::getStockingStatus());
                            });
                        });
                    break;
                case 'confirmed': // 已完成要排除清点中的状态
                    $ordersQuery->where('state', ReturnOrder::STATE_CONFIRMED)
                        ->whereHas('items', function ($query) {
                            $query->whereDoesntHave('stockTake');
                        });
                    break;
                default: // 正常查询
                    $ordersQuery->where('state', $state);
                    break;
            }
        }

        $ordersQuery->orderBy('id', 'desc');

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $data['exportName'] = ReturnOrderClientExcelWriter::getExcelName(Auth::user()->id, $warehouse->code);
            $data['list'] = (new ReturnOrderWriter($ordersQuery->with('warehouse')->get(), $data['exportName']))->toDataArray();
            try {
                $makeData = ReturnOrderClientExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    Auth::user(),
                    [
                        'taskHash' => [
                            'state'          => $state,
                            'queryOrderId'   => $queryOrderId,
                            'warehouseId'    => $warehouseId,
                            'queryDateRange' => $queryDateRange,
                            'SKU'            => $sku,
                        ],
                        'concurrency' => ReturnOrderClientExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $data['id'] = $makeData->getModelId();
                $res = (new AsyncTaskService())->redisLPush(ReturnOrderClientExcelWriter::TYPE, $data);
                return $this->response([
                    'res' => $res,
                    'taskName' => $data['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    ReturnOrderClientExcelWriter::$name . "异常信息 {$message}",
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_ASYNC,
                    ]
                );
                Helper::writeLog(
                    'async_excel_writer_log',
                    ReturnOrderClientExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                );
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));
        $orders->makeHidden(['price_table','prices_table']);  // 列表页不显示价格表，避免冗余请求

        return $this->response([
            'data' => $orders,
            'meta' => compact(
                'finishedCount',
                'draftCount',
                'confirmedCount',
                'deletedCount',
                'stockingCount',
            )
        ]);
    }

    public function confirm(Request $request, $id)
    {
        $order = $this->baseQuery->find($id);

        try {
            $order->runEvent('confirm');
            return $this->response();
        } catch (Exception $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    public function show($id, ShowRequest $request)
    {
        $order = $this->baseQuery->withTrashed()->with(['items.commodity', 'shipFrom'])->find($id);
        return $this->response($order->toArray());
    }

    public function update($id, Request $request)
    {
        $order = $this->baseQuery->find($id);

        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData = $request->only(['ref_no', 'package_type', 'shipping_channel_key', 'remark']);

        \DB::transaction(function () use ($orderData, $items, $addressData, $order) {
            $order->update($orderData);
            $order->shipFrom->update($addressData);

            $order->items()->each(function ($returnOrderItem) {
                $returnOrderItem->delete();
            });

            foreach ($items as $item) {
                $id = $item['key'];
                $count = $item['count'];

                $orderItem = new OrderItem();
                $orderItem->commodity_id = $id;
                $orderItem->count = $count;

                $order->items()->save($orderItem);
            }
        });

        return $this->response();
    }

    /**
     * @throws LogicException
     */
    public function batchStore(Request $request)
    {
        /** @var User|null $user */
        $user = \Auth::user();
        $reader = new ReturnOrderReader();
        try {
            $response = $reader->pushAsyncTask($request->file('file'));
            return $this->response($response);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
        }
    }

    public function store(Request $request)
    {
        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData = $request->only(['ref_no', 'package_type', 'shipping_channel_key', 'remark']);

        \DB::transaction(function () use ($orderData, $items, $addressData) {
            $order = new ReturnOrder($orderData);
            $order->user_id = \Auth::user()->id;
            $order->save();

            $address = new OrderAddress($addressData);
            $order->shipFrom()->save($address);

            foreach ($items as $item) {
                $id = $item['key'];
                $count = $item['count'];

                $orderItem = new OrderItem();
                $orderItem->commodity_id = $id;
                $orderItem->count = $count;

                $order->items()->save($orderItem);
            }
        });

        return $this->response();
    }

    public function destroy($id)
    {
        $order = $this->baseQuery->find($id);
        if ($order) {
            $order->delete();
        }

        return $this->response();
    }

    protected function routeNameSpace()
    {
        return 'home.return-orders';
    }
}
