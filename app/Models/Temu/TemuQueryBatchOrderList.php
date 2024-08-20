<?php

namespace App\Models\Temu;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Business\TemuQueryBatchOrderListService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryBatchOrderList
 * @package App\Models\Temu
 * @property int $id
 * @property int $batch_id
 * @property int $outbound_order_id
 * @property string $state
 * @property int $user_id
 * @property string $batch_order_no
 * @property array $split_order_list
 * @property OutboundOrder $outboundOder
 * @property TemuQueryBatchOrder $batchOrder
 *
 */
class TemuQueryBatchOrderList extends Model implements Auditable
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
        'batch_id',
        'batch_order_no',
        'outbound_order_id',
        'state',
        'split_order_list'            // 这里的 split_order_list 就是拆包后的结果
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

    public static function getStateMapCode($state): ?int
    {
        $map = [
            self::STATE_ACCEPTED => 10,
            self::STATE_SORTED => 30,
            self::STATE_PACKED => 40,
            self::STATE_SHIPPED => 50,
            self::STATE_CANCELLING => 55,
            self::STATE_CANCELLED => 60
        ];
        return $map[$state] ??  null;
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
                    $this->storeOutboundOrder();
                },
                'after' => function () {
                    $this->confirmOutboundOrder();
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

    public function outboundOrder(): HasOne
    {
        return $this->hasOne(OutboundOrder::class, 'id', 'outbound_order_id');
    }

    public function batchOrder(): BelongsTo
    {
        return $this->belongsTo(TemuQueryBatchOrder::class, 'batch_id', 'id');
    }

    /**
     * @desc 创建系统内出库单
     * @return void
     * @throws LogicException
     */
    public function storeOutboundOrder(): void
    {
        /** @var TemuQueryBatchOrderListService $service */
        $service = TemuService::getService(self::class);
        $service->storeOutboundOrder($this);
    }

    /**
     * @desc 确认出库单
     * @return void
     * @throws LogicException
     */
    public function confirmOutboundOrder(): void
    {
        if ($this->outboundOrder) {
            $this->outboundOrder->runEvent('confirm');
        }
        $this->batchOrder->checkSubState(self::STATE_ACCEPTED, 'multi_cast');
    }

    public function afterSort(): void
    {
        $this->batchOrder->checkSubState(self::STATE_SORTED, 'sort');
    }

    public function afterPack(): void
    {
        $this->batchOrder->checkSubState(self::STATE_PACKED, 'pack');
    }

    public function afterShip(): void
    {
        $this->batchOrder->checkSubState(self::STATE_SHIPPED, 'ship');
    }

    public function afterCancel(): void
    {
        $this->batchOrder->checkSubState(self::STATE_CANCELLING, 'cancel');
    }

    public function afterCancelFinish(): void
    {
        $this->batchOrder->checkSubState(self::STATE_CANCELLED, 'cancel_finish');
    }
}
