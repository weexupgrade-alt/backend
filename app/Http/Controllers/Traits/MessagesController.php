<?php

namespace App\Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Traits\MessageController\IndexRequest;
use App\InventoryLog;
use App\Message;
use App\Commodity;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

trait MessagesController
{
    use ResponseJSON;

    public function index(IndexRequest $request)
    {
        $namespace = $request->input('namespace');
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $filterUserId = $request->input('filter_userid');
        $filterPosition = $request->input('filter_position');
        $warehouseId = $request->input('warehouseId');
        $status = $request->input('status');
        $queryDateRange = $request->input("queryDateRange");
        $orderId = $request->input('orderId');

        // 精确查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $query = Message::query();

        $query->where('recipient_id', $this->currentUserIdentification())
            ->when($filterUserId, function ($query) use ($filterUserId) {
                $query->where('content->user_id', intval($filterUserId));
            })
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->when($filterPosition, function ($query) use ($filterPosition) {
                $query->where(DB::raw("content->>'position'"), strval($filterPosition));
            })
            ->when($warehouseId, function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            })
            ->when($namespace, function ($query) use ($namespace) {
                $query->where('namespace', $namespace);
            })
            ->when($orderId, function ($query) use ($orderId, &$removeTime) {
                $query->where('order_no', $orderId)
                    ->orWhere('tracking_no', $orderId);
                // 根据订单号查询，属于精确查询，不用限制时间了
                $removeTime = true;
            })
            ->when($multiSkuOrBarCode, function ($query) use ($multiSkuOrBarCode) {
                $skuOrBarcodeArray = explode(',', $multiSkuOrBarCode);
                $skuOrBarcodeArray = array_map('strval', $skuOrBarcodeArray);
                $query->whereIn('SKU', $skuOrBarcodeArray)
                    ->orWhereIn('barcode', $skuOrBarcodeArray)
                    ->orWhereIn('original_barcode', $skuOrBarcodeArray);
            });

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();

            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('messages.index.time-range-exceeded'));
            }
        }

        // 应用时间过滤：如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $query->whereBetween('created_at', [$fromDate, $toDate]);
        }
        if ($status) {
            $query->where('status', $status);
        } else {
            // 如果没有传递状态参数，那么默认只显示未读数据， 但是先看一下有没有未读的数据
            // 没有未读的数据，那么还是要正常显示 已读的数据
            $query2 = clone $query;
            if ($query2->where('status', Message::STATUS_UNREAD)->count() > 0) {
                $query->where('status', Message::STATUS_UNREAD);
            }
        }
        $query->orderByDesc('created_at');

        $perPage = $request->input('perPage', 25);
        $paginated = $query->paginate($perPage);
        $modifiedItems = $paginated->getCollection()->transform(function ($message) {
            $template = $message->template;
            $content = $message->content;
            if ($message->template == 'bulk_to_common') {
                if (!empty($content['source_position']) && is_array($content['source_position'])) {
                    // 从源储位:source_position中的:tracking中拿出:count件到储位:position
                    $c = '';
                    foreach ($content['source_position'] as $p) {
                        // @codingStandardsIgnoreLine
                        $c .= '从源储位' . ($p['container'] ?? '') . '中的' . ($p['tracking'] ?? '') . '中拿出' . ($p['count'] ?? '') . '件到储位' . ($content['position'] ?? '') . '，';
                    }
                    $content['source_position'] = trim($c, '，');
                } else {
                    $bulkCommodity = Commodity::withTrashed()->where('barCode', $message['content']['origin_barcode'])->first();
                    if ($bulkCommodity) {
                        // 数量:count，储位:position。源储存位置:source_position
                        // 有内容，且为字符串，则直接使用source_position
                        // 否则去日志中查询变更的储位
                        if (is_string($content['source_position']) && !empty($content['source_position'])) {
                            $sourcePosition = $content['source_position'];
                        } else {
                            $sourcePosition = $this->findSourcePosition($bulkCommodity->id);
                        }
                        // @codingStandardsIgnoreLine
                        $content['source_position'] = '数量' . ($content['count'] ?? '') . '，储位' . ($content['position'] ?? '') . '。源储存位置' . $sourcePosition;
                    } else {
                        $content['source_position'] = '';
                    }
                }
                $message->content = Helper::showMessage($template, $content);
            } else {
                $message->content = Helper::showMessage($template, $content);
            }
            return $message;
        });
        $paginated->setCollection($modifiedItems);
        return $this->response($paginated);
    }

    private function findSourcePosition($commodityID)
    {
        $items = WarehouseStorageBoxCommodity::query()
            ->whereHas('box', function ($query) {
                return $query->whereNotNull('container_id');
            })
            ->where('commodity_id', $commodityID)
            ->where('mounted_count', '>', 0)
            ->get();

        $containerIds = [];

        if (count($items) > 0) {
            foreach ($items as $item) {
                $box = $item->box;
                $containerIds[] = $box->container_id;
            }
        } else {
            //如果根据box查不到 则到日志里查询
            $logs = WarehouseInventoryLog::query()
                ->where('event', InventoryLog::EVENT_BULK_STORAGE_CHANGE)
                ->whereRaw("meta @> ?", json_encode(['change-type' => 'outbound']))
                //由于存在commodity_id为字符串情况，所以多写个OR包含字符串的$commodityID
                ->whereRaw("(meta @> ? OR meta @> ?)", [json_encode(['commodity_id' => intval($commodityID)]), json_encode(['commodity_id' => $commodityID])])
                ->get();

            foreach ($logs as $log) {
                $containerIds[] = $log->meta['container_id'];
            }
        }
        $containerIds = collect($containerIds)->unique();
        $sourceContainers = [];

        foreach ($containerIds as $pid) {
            $containerId = $pid;
            $warehouseId = 1;

            if (is_numeric($pid)) {
                $container = WarehouseStorage::find($pid);
                $containerId = $container->join_container_id ?? $pid;
                $warehouseId = $container->warehouse_id ?? $warehouseId;
            }

            $sourceContainers[] = $containerId . "($warehouseId)";
        }

        return implode(' ', collect($sourceContainers)->unique()->all());
    }

    /**
     * 批量设置全部消息为已读
     * @return \Illuminate\Http\JsonResponse
     */
    public function readAllBatch()
    {
        Message::query()
            ->where('recipient_id', Auth::user()->id)
            ->where('status', Message::STATUS_UNREAD)
            ->get()
            ->each(function ($message) {
                $message->status = Message::STATUS_READ;
                $message->read_at = now();
                $message->save();
            });

        return $this->response([
            'unreadMessageCount' => 0,
        ], Helper::trans('messages.read-all-batch.mark-all-success'));
    }

    public function show($id)
    {
        $message = Message::query()->find($id);

        $message->status = Message::STATUS_READ;
        $message->read_at = now();
        $message->save();
        return $this->response($message);
    }

    protected function currentUserIdentification()
    {
        return $this->currentUser()->id;
    }

    protected function currentUser()
    {
        return Auth::user();
    }

    protected function viewNamespace()
    {
        return 'home.messages';
    }
}
