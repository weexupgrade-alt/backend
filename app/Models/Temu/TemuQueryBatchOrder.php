<?php

namespace App\Models\Temu;

use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryBatchOrder
 * @package App\Models\Temu
 * @property int $id
 * @property string $cw_provider_code
 * @property string $cw_provider_name
 * @property string $cw_custom_code
 * @property string $user_id
 * @property string $cw_app_key
 * @property string $cw_access_token
 * @property string $platform
 * @property string $cw_warehouse_code
 * @property string $cw_warehouse_name
 * @property string $cw_warehouse_region_code
 * @property string $logistics_product_list
 * @property string $batch_order_no
 * @property string $estimated_delivery_time
 * @property string $estimated_shipping_time
 * @property array $order_list
 * @property array $consignee
 * @property string $create_order_ts
 * @property string $interface_type
 * @property string $source_app_key
 * @property string $target_app_key
 * @property string $scene
 * @property string $sign
 * @property string $state
 * @property TemuQueryBatchOrderList $orderList
 */
class TemuQueryBatchOrder extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use StateMachine;
    use softDeletes;
    use AuditableTrait;

    public const STATE_DRAFT = 'draft';
    public const STATE_ACCEPTED = 'accepted'; // 10 接单成功
    public const STATE_MULTI_CASTED = 'multi_casted'; // 20 组波成功
    public const STATE_SORTED = 'sorted'; // 30 拣货完成
    public const STATE_PACKED = 'packed'; // 40 打包完成
    public const STATE_SHIPPED = 'shipped'; // 50 发货完成
    public const STATE_CANCELLING = 'cancelling'; // 55 订单取消接单成功（异步）
    public const STATE_CANCELLED = 'cancelled'; // 60 订单取消成功

    protected $fillable = [
        'cw_provider_code',
        'cw_provider_name',
        'cw_custom_code',
        'user_id',
        'cw_app_key',
        'cw_access_token',
        'platform',
        'cw_warehouse_code',
        'cw_warehouse_name',
        'cw_warehouse_region_code',
        'logistics_product_list',
        'batch_order_no',
        'estimated_delivery_time',
        'estimated_shipping_time',
        'order_list',
        'consignee',
        'create_order_ts',
        'interface_type',
        'source_app_key',
        'target_app_key',
        'scene',
        'sign',
        'state'
    ];

    /*
     *  这里描述一下 order_list consignee 的数据结构
     *  或者不使用 cats,自定义 get 和 set 方法，对数据进行描述
    [
        {
        "cwSkuCode": "auto_sku_001",
        "orderSn": "o00002",
        "qty": 2
        }
    ]
    {
        "addressLine1": "address1 Postfiliale 560",
        "addressLine2": "",
        "cityName": "Mayo",
        "email": "1receivertest@w.com.cn",
        "houseNo": "12345",
        "mobile": "1234567890",
        "postCode": "32066",
        "receiptName": "apitestlong001",
        "regionCode": "US",
        "stateName": "FL"
    }
    */
    protected $casts = [
        'logistics_product_list' => 'array',
        'order_list' => 'array',
        'consignee' => 'array',
    ];

    protected $appends = [
        'logistics_product',
    ];

    public static function getStatesList(): array
    {
        return [
            self::STATE_DRAFT,
            self::STATE_ACCEPTED,
            self::STATE_MULTI_CASTED,
            self::STATE_SORTED,
            self::STATE_PACKED,
            self::STATE_SHIPPED,
            self::STATE_CANCELLING,
            self::STATE_CANCELLED
        ];
    }

    public static function getStateMapCode($state): int
    {
        $map = [
            self::STATE_ACCEPTED => 10,
            self::STATE_MULTI_CASTED => 20,
            self::STATE_SORTED => 30,
            self::STATE_PACKED => 40,
            self::STATE_SHIPPED => 50,
            self::STATE_CANCELLING => 55,
            self::STATE_CANCELLED => 60
        ];
        return $map[$state] ?? -1;
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $events = [
            [
                'name' => 'accept',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_ACCEPTED,
                'after' => function () {
                    $this->triggerSubEvent('accept');
                }
            ],
            [
                'name' => 'multi_cast',
                'from' => static::STATE_ACCEPTED,
                'to' => static::STATE_MULTI_CASTED,
            ],
            [
                'name' => 'sort',
                'from' => static::STATE_MULTI_CASTED,
                'to' => static::STATE_SORTED,
            ],
            [
                'name' => 'pack',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_PACKED,
            ],
            [
                'name' => 'ship',
                'from' => static::STATE_PACKED,
                'to' => static::STATE_SHIPPED,
            ],
            [
                'name' => 'cancel',
                'from' => [static::STATE_ACCEPTED, static::STATE_MULTI_CASTED,static::STATE_SORTED, static::STATE_PACKED],
                'to' => static::STATE_CANCELLING,
            ],
            [
                'name' => 'cancel_finish',
                'from' => static::STATE_CANCELLING,
                'to' => static::STATE_CANCELLED,
            ],
        ];

        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }

    /**
     * @desc 循环创建系统小包订单
     * @param string $eventName
     * @return void
     */
    private function triggerSubEvent(string $eventName): void
    {
        $this->orderList->each(function (TemuQueryBatchOrderList $order) use ($eventName) {
            if ($order->canRunEvent($eventName)) {
                $order->runEvent($eventName);
            }
        });
    }

    /**
     * 检查子订单状态
     * @param string $state 子订单状态
     * @param string $event 本模型要执行的事件
     * @throws LogicException
     */
    public function checkSubState(string $state, string $event): void
    {
        /** @phpstan-ignore-line */
        $check = $this->orderList->every(function (TemuQueryBatchOrderList $order) use ($state) {
            return $state == $order->refresh()->currentState();
        });
        if ($check) {
            $this->runEvent($event);
        }
    }

    public function getLogisticsProductAttribute(): string
    {
        return Arr::get($this->logistics_product_list, '0', '');
    }

    public function getStatusAttribute(): int
    {
        return self::getStateMapCode($this->currentState());
    }

    public function orderList(): HasMany
    {
        return $this->hasMany(TemuQueryBatchOrderList::class, 'batch_id', 'id');
    }
}
