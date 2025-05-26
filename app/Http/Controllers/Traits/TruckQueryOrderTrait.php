<?php

namespace App\Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Models\TruckQueryOrder;
use App\Services\Business\AsyncTask\ExcelReader\Service\TruckQueryOrderReader;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

trait TruckQueryOrderTrait
{
    protected $userId;
    protected $isUser = false;
    protected function buildQuery($query, $request)
    {
        $request->validate([
            'status' => 'string|in:draft,quering,auto_responsed,answered,used,outdated',
            'userId' => 'numeric|gte:80000',
            'user_id' => 'numeric|gte:80000',
            'querySN' => 'alpha_num|max:18',
            'query_sn' => 'alpha_num|max:18',
            'liveOrDrop' => 'string|in:live,drop',
            'live_or_drop' => 'string|in:live,drop',
            'predictedDeliveryStart' => 'date',
            'predicted_delivery_start' => 'date',
            'predictedDeliveryEnd' => 'date',
            'predicted_delivery_end' => 'date',
            'orderBy' => 'string|in:status,created_at',
            'orderDir' => 'string|in:asc,desc'
        ]);
        TruckQueryOrder::checkOutdated();
        // 筛选用户
        $userId = isset($this->userId) ? $this->userId : $request->input('userId') ?? $request->input('user_id');
        if ($userId) {
            $query->where('userId', $userId);
        }
        // 查询单状态
        $status = $request->input('status');
        if ($status) {
            if ($status == TruckQueryOrder::STATE_ANSWERED) {
                $query->where(function ($subq) {
                    return $subq->where('status', TruckQueryOrder::STATE_ANSWERED)
                        ->orWhere('status', TruckQueryOrder::STATE_AUTO_RESPONSED);
                });
            } else {
                $query->where('status', $status);
            }
        }
        // 查询单号
        $querySN = $request->input('querySN') ?? $request->input('query_sn');
        if ($querySN) {
            $query->where('querySN', $querySN);
        }

        $liveOrDrop = $request->input('liveOrDrop') ?? $request->input('live_or_drop');
        if ($liveOrDrop) {
            $query->where('liveOrDrop', $liveOrDrop);
        }

        // 预计送达开始时间
        $predictedStart = $request->input('predictedDeliveryStart') ?? $request->input('predicted_delivery_start');
        if ($predictedStart) {
            $query->where('predictedDeliveryStart', '>=', $predictedStart);
        }

        // 预计送达结束时间
        $predictedEnd = $request->input('predictedDeliveryEnd') ?? $request->input('predicted_delivery_end');
        if ($predictedEnd) {
            $query->where('predictedDeliveryEnd', '>=', $predictedEnd);
        }

        if ($request->has('orderBy')) {
            $query->orderBy($request->input('orderBy'), $request->input('orderDir', 'desc'));
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }

    protected function getOrder($id)
    {
        $order = TruckQueryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("询价单未找到");
        }
        if ($this->isUser && $order->userId != $this->userId) {
            throw new LogicException("您不能使用这个询价单");
        }
        $order->append('charge_items');
        return $order;
    }
    protected function editOrder(TruckQueryOrder $order, Request $request)
    {
        /** @phpstan-ignore-next-line */
        if ($request->has('client_remark') ?? $request->has('clientRemark')) {
            $order->client_remark = $request->input('client_remark') ?? $request->input('clientRemark');
            $order->save();
        } else {
            if ($order->currentState() != TruckQueryOrder::STATE_DRAFT) {
                throw new LogicException("不能修改询价单");
            }
            foreach ($order->getFillable() as $key) {
                if ($request->has($key)) {
                    $tmp = $request->input($key);
                    if (!is_null($tmp)) {
                        if ($key == 'predictedDeliveryStart') {
                            $tmp = Carbon::parse($request->input($key))->timezone(config('app.timezone'));
                        }
                        if ($key == 'predictedDeliveryStart' && Carbon::now()->isAfter($tmp)) {
                            throw new LogicException("预计到港时间需要晚于当前时间");
                        }
                        $order->setAttribute($key, $tmp);
                    }
                }
            }
            $vali = validator($order->toArray(), TruckQueryOrder::$rules);
            if ($vali->fails()) {
                throw new LogicException($vali->errors()->first());
            }
            $order->checkdate()->save();
            if ($request->has('event')) {
                $order->runEvent($request->input('event'));
            }
        }
    }
    protected function importFromExcel(Request $request)
    {
        if (!$this->userId) {
            throw new LogicException("未找到用户");
        }
        $count = 0;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $read = new TruckQueryOrderReader();
            Excel::import($read, $file);
            $data = $read->getSheetData();
            if (count($data) < 1) {
                throw new LogicException("没有找到需要导入的数据");
            }
            $userId = $this->userId;
            DB::transaction(function () use ($data, $userId, &$count) {
                foreach ($data as $row) {
                    $count++;
                    $order = new TruckQueryOrder($row);
                    $order->userId = $userId;
                    $order->fillDefault()->checkDate()->save();
                }
            });
        }
        return $count;
    }
}
