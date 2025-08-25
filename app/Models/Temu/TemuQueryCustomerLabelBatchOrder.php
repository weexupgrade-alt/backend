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
 * Class TemuQueryCustomerLabelBatchOrder
 *
 * @package App\Models\Temu
 * @property int $id
 * @property string $cw_provider_code
 * @property string $cw_provider_name
 * @property string $cw_custom_code
 * @property string $uid
 * @property string $cw_app_key
 * @property string $cw_access_token
 * @property string $platform
 * @property string $sign
 * @property string $cw_warehouse_code
 * @property string $cw_warehouse_name
 * @property string $cw_warehouse_region_code
 * @property string $logistics_product
 * @property string $batch_order_no
 * @property string $estimated_delivery_time
 * @property string $estimated_shipping_time
 * @property array $order_list
 * @property string $create_order_ts
 * @property string $carrier_name
 * @property string $tracking_number
 * @property string $shipping_label
 * @property string $img_type
 * @property string $img_rotate_degree
 * @property string $carrier_service
 * @property string $interface_type
 * @property string $source_app_key
 * @property string $target_app_key
 * @property string $scene_id
 * @property int $status
 * @property string $origin_tracking_number
 * @property \Illuminate\Database\Eloquent\Collection $bulkOrderList
 * @property int $user_id 关联用户id
 * @property string $state 发货单跟进状态
 * @property array|null $logistics_product_list 可以用的物流产品列表
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read int|null $bulk_order_list_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class TemuQueryCustomerLabelBatchOrder extends Model implements Auditable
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
        'sign',
        'cw_warehouse_code',
        'cw_warehouse_name',
        'cw_warehouse_region_code',
        'logistics_product_list',
        'batch_order_no',
        'estimated_delivery_time',
        'estimated_shipping_time',
        'order_list',
        'create_order_ts',
        'carrier_name',
        'tracking_number',
        'shipping_label',
        'img_type',
        'img_rotate_degree',
        'carrier_service',
        'interface_type',
        'source_app_key',
        'target_app_key',
        'scene_id',
        'origin_tracking_number'
    ];


    /*
     *  这里描述一下 order_list  的数据结构
     *  或者不使用 cats,自定义 get 和 set 方法，对数据进行描述
    [
        {
        "cwSkuCode": "auto_sku_001",
        "orderSn": "o00002",
        "qty": 2
        }
    ]
    */
    protected $casts = [
        'order_list' => 'array',
        'logistics_product_list' => 'array'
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
                'name' => 'sort',
                'from' => static::STATE_ACCEPTED,
                'to' => static::STATE_SORTED,
            ],
            [
                'name' => 'ship',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_SHIPPED,
            ],
            [
                'name' => 'cancel',
                'from' => [static::STATE_DRAFT,static::STATE_ACCEPTED, static::STATE_SORTED],
                'to' => static::STATE_CANCELLED,
                'after' => function () {
                    $this->afterCancel();
                }
            ],
        ];

        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }

    /**
     * @desc 设置删除原因
     * @param string $reason
     * @return void
     */
    public function setDeleteReason(string $reason): void
    {
        $this->bulkOrderList->each(function (TemuQueryCustomerLabelBatchOrderList $order) use ($reason) {
            $order->delete_reason = $reason;
            $order->save();
        });
    }

    /**
     * @desc 循环创建系统内部大宗三方上传订单
     * @param string $eventName
     */
    private function triggerSubEvent(string $eventName): void
    {
        $this->bulkOrderList->each(function (TemuQueryCustomerLabelBatchOrderList $order) use ($eventName) {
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
        $check = $this->bulkOrderList->every(function (TemuQueryCustomerLabelBatchOrderList $order) use ($state) {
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

    /**
     * @return HasMany
     */
    public function bulkOrderList(): HasMany
    {
        return $this->hasMany(TemuQueryCustomerLabelBatchOrderList::class, 'bulk_batch_id', 'id');
    }

    public function afterCancel(): void
    {
        $this->triggerSubEvent('cancel');
        $this->delete();
    }
}
