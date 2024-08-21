<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class OrderLogistics extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $guarded = [];

    protected $table = 'v2_order_logistics';

    protected $fillable = [
        'orderable_id',
        'orderable_type',
        'channel',
        'channel_key',
        'city',
        'state',
        'country',
        'country_code',
        'postal_code',
        'time_zone',
        'event_time',
        'event_code',
        'event_description',
        'event_cn_description',
    ];

    public static $teateToTimeZone = [
        'AL' => 'America/Chicago',
        'AK' => 'America/Anchorage',
        'AZ' => 'America/Phoenix',
        'AR' => 'America/Chicago',
        'CA' => 'America/Los_Angeles',
        'CO' => 'America/Denver',
        'CT' => 'America/New_York',
        'DE' => 'America/New_York',
        'FL' => 'America/New_York',
        'GA' => 'America/New_York',
        'HI' => 'Pacific/Honolulu',
        'ID' => 'America/Boise',
        'IL' => 'America/Chicago',
        'IN' => 'America/Indiana/Indianapolis',
        'IA' => 'America/Chicago',
        'KS' => 'America/Chicago',
        'KY' => 'America/New_York',
        'LA' => 'America/Chicago',
        'ME' => 'America/New_York',
        'MD' => 'America/New_York',
        'MA' => 'America/New_York',
        'MI' => 'America/Detroit',
        'MN' => 'America/Chicago',
        'MS' => 'America/Chicago',
        'MO' => 'America/Chicago',
        'MT' => 'America/Denver',
        'NE' => 'America/Chicago',
        'NV' => 'America/Los_Angeles',
        'NH' => 'America/New_York',
        'NJ' => 'America/New_York',
        'NM' => 'America/Denver',
        'NY' => 'America/New_York',
        'NC' => 'America/New_York',
        'ND' => 'America/Chicago',
        'OH' => 'America/New_York',
        'OK' => 'America/Chicago',
        'OR' => 'America/Los_Angeles',
        'PA' => 'America/New_York',
        'RI' => 'America/New_York',
        'SC' => 'America/New_York',
        'SD' => 'America/Chicago',
        'TN' => 'America/Chicago',
        'TX' => 'America/Chicago',
        'UT' => 'America/Denver',
        'VT' => 'America/New_York',
        'VA' => 'America/New_York',
        'WA' => 'America/Los_Angeles',
        'WV' => 'America/New_York',
        'WI' => 'America/Chicago',
        'WY' => 'America/Denver',
    ];

    public const CODE_ACCEPTED = [
        'code' => 'ACCEPTED',
        'en' => 'accepted',
        'cn' => '已接受',
    ];

    public const CODE_PICKED_UP = [
        'code' => 'PICKED UP',
        'en' => 'picked up',
        'cn' => '已取件',
    ];

    public const CODE_OUT_FOR_DELIVERY = [
        'code' => 'OUT FOR DELIVERY',
        'en' => 'out for delivery',
        'cn' => '外出投递',
    ];

    public const CODE_IN_TRANSIT = [
        'code' => 'IN TRANSIT',
        'en' => 'in transit',
        'cn' => '转运中',
    ];

    public const CODE_ON_THE_WAY = [
        'code' => 'ON THE WAY',
        'en' => 'on the way',
        'cn' => '在途',
    ];

    public const CODE_DELIVERED = [
        'code' => 'DELIVERED',
        'en' => 'delivered',
        'cn' => '送达',
    ];

    public const CODE_EXCEPTION = [
        'code' => 'EXCEPTION',
        'en' => 'exception',
        'cn' => '异常',
    ];

    /**
     * 根据给定的订单号获取物流信息，按照最新状态倒序排列
     */
    public static function getLatestStatusByOrderIds($order_ids, $type = 'App\OutboundOrder')
    {
        return  self::whereIn('orderable_id', $order_ids)->where('orderable_type', $type)
            ->get()->groupBy('orderable_id')->sortByDesc('event_time');
    }

    /**
     * 根据订单 id 获取订单的完整物流轨迹信息
     * @param mixed $orderId
     * @param string $type
     * @return mixed
     */
    public static function getFullOrderLogisticsByOrderId($orderId, $type = 'App\OutboundOrder')
    {
        return self::where('orderable_id', $orderId)
            ->where('orderable_type', $type)
            ->orderBy('id', 'desc')
            ->orderBy('event_time', 'desc')
            ->get();
    }
}
