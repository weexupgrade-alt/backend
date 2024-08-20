<?php

namespace App\Models\Temu;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Business\TemuQueryBulkBatchOrderListService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryBulkBatchOrderList
 * @package App\Models\Temu
 * @property int $id
 * @property int $bulk_batch_id
 * @property int $bulk_outbound_order_id
 * @property array $split_order_list
 * @property string $state
 * @property BulkOutboundOrder $bulkOutboundOder
 * @property TemuQueryBulkBatchOrder $bulkBatchOrder
 */
class TemuQueryBulkBatchOrderList extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;
    use StateMachine;

    public const STATE_DRAFT = 'draft';
    public const STATE_ACCEPTED = 'accepted'; // 10 接单成功
    public const STATE_SORTED = 'sorted'; // 30 拣货完成
    public const STATE_PACKED = 'packed'; // 40 打包完成
    public const STATE_SHIPPED = 'shipped'; // 50 发货完成
    public const STATE_CANCELLING = 'cancelling'; // 55 订单取消接单成功（异步）
    public const STATE_CANCELLED = 'cancelled'; // 60 订单取消成功

    protected $fillable = [
        'user_id',
        'batch_order_no',
        'bulk_batch_id',
        'bulk_outbound_order_id',
        'split_order_list',            // 大宗不会拆包
        'state'
    ];


    /*
    [
        {
        "cwSkuCode": "auto_sku_001",
        "orderSn": "o00002",
        "qty": 2
        }
    ]*/
    protected $casts = [
        'split_order_list' => 'array',
    ];

    protected $appends = [
        'status',
    ];

    public static function getStatesList(): array
    {
        return [
            self::STATE_DRAFT,
            self::STATE_ACCEPTED,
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
            self::STATE_SORTED => 30,
            self::STATE_PACKED => 40,
            self::STATE_SHIPPED => 50,
            self::STATE_CANCELLING => 55,
            self::STATE_CANCELLED => 60
        ];
        return $map[$state] ??  -1;
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $events = [
            [
                'name' => 'accept',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_ACCEPTED,
                'before' => function () {
                    $this->storeBulkOutboundOrder();
                },
                'after' => function () {
                    $this->confirmBulkOutboundOrder();
                }
            ],
            [
                'name' => 'sort',
                'from' => static::STATE_ACCEPTED,
                'to' => static::STATE_SORTED,
                'after' => function () {
                    $this->afterSort();
                }
            ],
            [
                'name' => 'pack',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_PACKED,
                'after' => function () {
                    $this->afterPack();
                }
            ],
            [
                'name' => 'ship',
                'from' => [static::STATE_SORTED,static::STATE_PACKED],
                'to' => static::STATE_SHIPPED,
                'after' => function () {
                    $this->afterShip();
                }
            ],
            [
                'name' => 'cancel',
                'from' => [static::STATE_ACCEPTED,static::STATE_SORTED,static::STATE_PACKED],
                'to' => static::STATE_CANCELLING,
                'after' => function () {
                    $this->afterCancel();
                }
            ],
            [
                'name' => 'cancel_finish',
                'from' => static::STATE_CANCELLING,
                'to' => static::STATE_CANCELLED,
                'after' => function () {
                    $this->afterCancelFinish();
                }
            ],
        ];

        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }

    public function getStatusAttribute(): int
    {
        return self::getStateMapCode($this->currentState());
    }

    public function bulkOutboundOrder(): HasOne
    {
        return $this->hasOne(BulkOutboundOrder::class, 'id', 'bulk_outbound_order_id');
    }

    public function bulkBatchOrder(): BelongsTo
    {
        return $this->belongsTo(TemuQueryBulkBatchOrder::class, 'bulk_batch_id', 'id');
    }


    /**
     * @desc 创建系统内的大宗三方上传订单
     * @return void
     * @throws LogicException
     */
    public function storeBulkOutboundOrder(): void
    {
        /** @var TemuQueryBulkBatchOrderListService $service */
        $service = TemuService::getService(self::class);
        $service->storeBulkOutboundOrder($this);
    }


    /**
     * @desc 确认大宗三方上传订单
     * @return void
     * @throws LogicException
     */
    public function confirmBulkOutboundOrder(): void
    {
        if ($this->bulkOutboundOrder) {
            $this->bulkOutboundOrder->runEvent('to_lock_and_sort');
        }
        $this->bulkBatchOrder->checkSubState(self::STATE_ACCEPTED, 'multi_cast');
    }

    public function afterSort(): void
    {
        $this->bulkBatchOrder->checkSubState(self::STATE_SORTED, 'sort');
    }

    public function afterPack(): void
    {
        $this->bulkBatchOrder->checkSubState(self::STATE_PACKED, 'pack');
    }

    public function afterShip(): void
    {
        $this->bulkBatchOrder->checkSubState(self::STATE_SHIPPED, 'ship');
    }

    public function afterCancel(): void
    {
        $this->bulkBatchOrder->checkSubState(self::STATE_CANCELLING, 'cancel');
    }

    public function afterCancelFinish(): void
    {
        $this->bulkBatchOrder->checkSubState(self::STATE_CANCELLED, 'cancel_finish');
    }
}
