<?php

namespace App\Http\Controllers\Traits;

use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
use Carbon\Carbon;
use Illuminate\Http\Request;

trait TruckDeliveryOrderTrait
{
    protected $userId;
    protected $is_user = false;
    protected function buildQuery($query, Request $request)
    {
        $request->validate([
            'state' => 'string|in:draft,submitted,appointed,loaded,delivered,unloaded,returned,finished,uncharged',
            'userId' => 'numeric|gte:80000',
            'user_id' => 'numeric|gte:80000',
            'deliverySN' => 'alpha_num|max:16',
            'delivery_sn' => 'alpha_num|max:16',
            'containerNumber' => 'alpha_num|max:11',
            'container_number' => 'alpha_num|max:11',
            'arrivedAtRange' => 'string|max:23',
            'arrived_at_range' => 'string|max:23',
            'orderBy' => 'string|in:state,created_at,arrivedAt,shipUnloadAt,freeChargeUntil',
            'orderDir' => 'string|in:asc,desc'
        ]);
        // 送货单状态
        $state = $request->input('state');
        if ($state) {
            $query->where('state', $state);
        }
        // 关联的 CLIENT_ID
        $user_id = $request->input('userId') ?? $request->input('user_id');
        if ($user_id) {
            $query->where('userId', $user_id);
        }
        // 送货单号
        $delivery_sn = $request->input('deliverySN') ?? $request->input('delivery_sn');
        if ($delivery_sn) {
            $query->where('deliverySN', 'like', '%'.$delivery_sn.'%');
        }
        // 柜号
        $container_number = $request->input('containerNumber') ?? $request->input('container_number');
        if ($container_number) {
            $query->where('containerNumber', 'like', '%'.$container_number.'%');
        }
        // 到港时间
        $arrived_at_range = $request->input('arrivedAtRange') ?? $request->input('arrived_at_range');
        if ($arrived_at_range) {
            list($startDate, $endDate) = explode(' - ', $arrived_at_range);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('arrivedAt', [$from, $to]);
        }
        $query->with('queryOrder:id,querySN');

        if ($request->has('orderBy')) {
            $query->orderBy($request->input('orderBy'), $request->input('orderDir', 'desc'));
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }
    protected function getOrder($id)
    {
        $order = TruckDeliveryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("送货单未找到");
        }
        if ($this->is_user && $order->userId != $this->userId) {
            throw new LogicException("您不能访问这个送货单");
        }
        return $order;
    }
    protected function editOrder(TruckDeliveryOrder $order, Request $request)
    {
        foreach ($order->getFillable() as $key) {
            if ($request->has($key)) {
                $tmp = $request->input($key);
                if (!is_null($tmp)) {
                    if ($key == 'freeChargeUntil' || ends_with($key, '_at') || ends_with($key, 'At')) {
                        $tmp = Carbon::parse($request->input($key))->timezone(config('app.timezone'));
                    }
                    if ($key == 'email') {
                        $emailVali = validator(['emails' =>explode(',', $request->input('email'))], ['emails.*'=>'required|email']);
                        if ($emailVali->fails()) {
                            throw new LogicException('邮件地址不正确');
                        }
                    }
                }
                $order->editable($key)->updateAndSaveHistory($key, $tmp);
            }
        }
        if ($request->input('dourl')) {
            $order->saveDourl($request->input('dourl'));
        }
        $order->checkDetails();
        $vali = validator($order->toArray(), TruckDeliveryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        if ($request->input('extra_files') === []) {
            // extra_files 不能提交空数组
            throw new LogicException('超重文件不能为空');
        }
        if ($order->requireOverweightFile()) {
            throw new LogicException('请提交超重文件');
        }
        if ($request->has('event')) {
            $event = $request->input('event');
            if (!in_array($event, ['submit','appoint','load','deliver','unload','return','finish'])) {
                throw new LogicException('您不能执行当前事件');
            }
            $order->runEvent($event);
        }
        $order->save();
    }
    protected function createOrder($validatedData)
    {
        $query = TruckQueryOrder::find($validatedData['queryId']);
        if (empty($query)) {
            throw new LogicException("询价单未找到");
        }
        if (!$query->isAnswered()) {
            throw new LogicException("询价单必须是已回复的");
        }
        $query->valid();

        $emailVali = validator(['emails' =>explode(',', $validatedData['email'])], ['emails.*'=>'required|email']);
        if ($emailVali->fails()) {
            throw new LogicException('邮件地址不正确');
        }
        $order = new TruckDeliveryOrder($validatedData);
        if (isset($validatedData['arrivedAt'])) {
            $order->arrivedAt = Carbon::parse($validatedData['arrivedAt']);
        }
        if (isset($validatedData['shipUnloadAt'])) {
            $order->shipUnloadAt = Carbon::parse($validatedData['shipUnloadAt']);
        }
        if (isset($validatedData['dourl'])) {
            $order->saveDourl($validatedData['dourl']);
        }
        $order->chargeTable = $query->charge_items;
        $order->userId = $query->userId;
        $order->deliverySN = TruckDeliveryOrder::generateSN($query->userId);
        $order->checkDetails()->save();
        $query->checkUse();
        return $order;
    }
}
