<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class OrderLogistics extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $guarded = [];

    /**
     * 根据给定的订单号获取物流信息，按照最新状态倒序排列
     */
    public static function getLatestStatusByOrderIds($order_ids, $type = 'App\OutboundOrder')
    {
        return  self::whereIn('orderable_id', $order_ids)->where('orderable_type', $type)
            ->get()->groupBy('orderable_id')->sortByDesc('status_time');
    }
}
