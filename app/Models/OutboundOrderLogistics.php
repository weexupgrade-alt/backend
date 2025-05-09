<?php

namespace App\Models;

use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Carbon\CarbonTimeZone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\OutboundOrderLogistics
 *
 * @property int $id
 * @property string $orderable_type
 * @property int $orderable_id
 * @property string $channel 渠道
 * @property string $channel_key 渠道 key
 * @property string|null $city 市
 * @property string|null $state 州
 * @property string|null $country 国家
 * @property string|null $country_code 国家代码
 * @property string|null $postal_code 邮编
 * @property string|null $time_zone 事件时区（标准时区标识：America/New_York）
 * @property string|null $event_time 事件时间（UTC，格式为 Y-m-d H:i:s）
 * @property string|null $event_code 事件代码
 * @property string|null $event_description 事件描述
 * @property string|null $event_cn_description 事件中文描述
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class OutboundOrderLogistics extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $guarded = [];

    //protected $table = 'v2_order_logistics';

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
        'code'      => 'ACCEPTED',
        'en'        => 'accepted',
        'cn'        => '已接受',
        'temu_code' => '10016',
    ];

    public const CODE_PICKED_UP = [
        'code'      => 'PICKED UP',
        'en'        => 'picked up',
        'cn'        => '已取件',
        'temu_code' => '70500',
    ];

    public const CODE_OUT_FOR_DELIVERY = [
        'code'      => 'OUT FOR DELIVERY',
        'en'        => 'out for delivery',
        'cn'        => '外出投递',
        'temu_code' => '10017',
    ];

    public const CODE_IN_TRANSIT = [
        'code'      => 'IN TRANSIT',
        'en'        => 'in transit',
        'cn'        => '转运中',
        'temu_code' => '10014',
    ];

    public const CODE_ON_THE_WAY = [
        'code'      => 'ON THE WAY',
        'en'        => 'on the way',
        'cn'        => '在途',
        'temu_code' => '10014',
    ];

    public const CODE_DELIVERED = [
        'code'      => 'DELIVERED',
        'en'        => 'delivered',
        'cn'        => '送达',
        'temu_code' => '10021',
    ];

    public const CODE_EXCEPTION = [
        'code'      => 'EXCEPTION',
        'en'        => 'exception',
        'cn'        => '异常',
        'temu_code' => '10015',
    ];

    public static $codeMaps = [
        'accepted'          => self::CODE_ACCEPTED,
        'picked up'         => self::CODE_PICKED_UP,
        'out for delivery'  => self::CODE_OUT_FOR_DELIVERY,
        'in transit'        => self::CODE_IN_TRANSIT,
        'on the way'        => self::CODE_ON_THE_WAY,
        'delivered'         => self::CODE_DELIVERED,
        'exception'         => self::CODE_EXCEPTION,
    ];

    /**
     * 根据给定的订单号获取物流信息，按照最新状态倒序排列
     */
    public static function getLatestStatusByOrderIds($order_ids, $type = 'App\OutboundOrder')
    {
        return  self::whereIn('orderable_id', $order_ids)
            ->where('orderable_type', $type)
            ->orderBy('id', 'DESC')
            ->orderBy('event_time', 'desc')
            ->get()
            ->groupBy('orderable_id');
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

    /**
     * 根据订单 id 获取订单的完整物流轨迹信息转换为 temu 格式
     * @param mixed $orderId
     * @param string $type
     * @return mixed
     */
    public static function getFullOrderLogisticsForTemuByOrderId($orderId, $type = 'App\OutboundOrder')
    {
        $events = self::where('orderable_id', $orderId)
            ->where('orderable_type', $type)
            ->orderBy('id', 'desc')
            ->orderBy('event_time', 'desc')
            ->get();

        $temuEvents = [];
        foreach ($events as $event) {
            $temuEvents[] = [
                'timeZone'          => $event->time_zone ? self::getTimeZoneOffsetString($event->time_zone) : '', // 事件发生时区，需为当地准确时区，且要考虑冬令时/夏令时的切换，比如美国冬令时时区有美国本土（-5、-6、-7、-8），
                                                                                                        // 阿拉斯加（-9），夏威夷（-10），当变为夏令时时，时区要+1 字段格式：“GMT+08:00”、“GMT-06:00”
                'eventTime'         => strtotime($event->event_time),                                   // 事件发生时间
                'eventDescription'  => $event->event_description,                                       // 轨迹描述
                'eventStatus'       => self::$codeMaps[mb_strtolower($event->event_code)]['temu_code'], // 轨迹状态,枚举
                'location'          => $event->city,                                                    // 事件发生地点
                'eventCountry'      => $event->country,                                                 // 事件发生国家
                'eventProvince'     => $event->state,                                                   // 事件发生省份/州二字码缩写
                'eventCity'         => strtoupper($event->city),                                        // 事件发生城市, 需为英文，所有字母大写
                'eventZipCode'      => $event->postal_code,                                             // 事件发生地邮编
                'lastEvent'         => self::CODE_DELIVERED['code'] == $event->event_code ? 'Y' : 'N',  // 最后轨迹(Y/N),Y 表示当前订单后续不再有轨迹更新
            ];
        }

        return $temuEvents;
    }

    public static function getTimeZoneOffsetString(string $timeZone)
    {
        $carbon = Carbon::now(new CarbonTimeZone($timeZone));
        return 'GMT' . $carbon->getOffsetString();
    }
}
