<?php

namespace App\Models\Temu;

use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Temu\OrderConfirmStatus;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryBatchOrderListService;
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
 *
 * @package App\Models\Temu
 * @property int $id
 * @property int $batch_id
 * @property int $outbound_order_id
 * @property string $state
 * @property int $user_id
 * @property string $batch_order_no
 * @property array $split_order_list
 * @property string $delete_reason
 * @property OutboundOrder $outboundOder
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\Temu\TemuQueryBatchOrder $batchOrder
 * @property-read int $status
 * @property-read OutboundOrder|null $outboundOrder
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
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
    public const DELETE_REASON_SYSTEM_CONFIRM_FAIL = 'system_confirm_fail';
    public const DELETE_REASON_SYSTEM_ROLLBACK = 'system_rollback:label错误or追踪号错误';
    public const DELETE_REASON_ADMIN_DELETE = 'admin_delete';
    public const DELETE_REASON_TEMU_OPERATION = 'temu_operation';

    protected $fillable = [
        'user_id',
        'batch_id',
        'batch_order_no',
        'outbound_order_id',
        'state',
        'split_order_list',            // 这里的 split_order_list 就是拆包后的结果
        'delete_reason'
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
                'name' => 'ship',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_SHIPPED,
                'after' => function () {
                    $this->afterShip();
                }
            ],
            [
                'name' => 'cancel',
                'from' => [static::STATE_DRAFT,static::STATE_ACCEPTED,static::STATE_SORTED],
                'to' => static::STATE_CANCELLED,
                'after' => function () {
                    $this->afterCancel();
                }
            ],
        ];

        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }

    /**
     * @desc 是否可以修改订单信息
     */
    public function canChangeOrderInfo(): bool
    {
        return !in_array(
            $this->currentState(),
            [static::STATE_SHIPPED]
        );
    }

    public function getStatusAttribute(): int
    {
        return self::getStateMapCode($this->currentState());
    }

    public function outboundOrder(): HasOne
    {
        return $this->hasOne(OutboundOrder::class, 'id', 'outbound_order_id')
            ->where('order_type', OutboundOrder::TYPE_OUTBOUND_ORDER);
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
     */
    public function confirmOutboundOrder(): void
    {
        if ($this->outboundOrder) {
            Helper::writeLog('debug', 'TEMU OrderConfirmStatus Dispatch:' . json_encode([
                'outbound_order_id' => $this->outboundOrder->id  ?? '',
                'temu_query_batch_order_list_id' => $this->id ?? ''
            ]));
            OrderConfirmStatus::dispatch($this)->onQueue('temu:order-confirm-status')->afterCommit();
        } else {
            throw new LogicException('一件代发订单不存在');
        }
    }

    /**
     * @desc 拣货完成
     * @return void
     * @throws LogicException
     */
    public function afterSort(): void
    {
        $this->batchOrder->checkSubState(self::STATE_SORTED, 'sort');
    }

    /**
     * @desc 发货完成
     * @return void
     * @throws LogicException
     */
    public function afterShip(): void
    {
        $this->batchOrder->checkSubState(self::STATE_SHIPPED, 'ship');
    }

    public function afterCancel(): void
    {
        $this->outboundOrder->delete();
        $this->delete();
    }
}
