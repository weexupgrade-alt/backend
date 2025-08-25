<?php

namespace App\Models\Temu;

use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Temu\CustomerLabelOrderConfirmStatus;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryCustomerLabelBatchOrderListService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryCustomerLabelBatchOrderList
 *
 * @package App\Models\Temu
 * @property int $id
 * @property int $bulk_batch_id
 * @property int $bulk_outbound_order_id
 * @property array $split_order_list
 * @property string $state
 * @property string $delete_reason
 * @property OutboundOrder $bulkOutboundOder
 * @property int|null $user_id 关联用户id
 * @property string $batch_order_no 履约单号，主键
 * @property bool $has_apply_scan_form 是否已申请扫码表单
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\Temu\TemuQueryCustomerLabelBatchOrder|null $bulkBatchOrder
 * @property-read OutboundOrder|null $bulkOutboundOrder
 * @property-read int $status
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
// @codingStandardsIgnoreStart
class TemuQueryCustomerLabelBatchOrderList extends Model implements Auditable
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
    // @codingStandardsIgnoreStart
    public const DELETE_REASON_SYSTEM_ROLLBACK = 'system_rollback:label错误or追踪号错误';
    public const DELETE_REASON_ADMIN_DELETE = 'admin_delete';
    public const DELETE_REASON_TEMU_OPERATION = 'temu_operation';

    protected $fillable = [
        'user_id',
        'batch_order_no',
        'bulk_batch_id',
        'bulk_outbound_order_id',
        'split_order_list',            // 大宗不会拆包
        'state',
        'delete_reason',
        'has_apply_scan_form',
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

    public function getStatusAttribute(): int
    {
        return self::getStateMapCode($this->currentState());
    }

    public function bulkOutboundOrder(): HasOne
    {
        return $this->hasOne(OutboundOrder::class, 'id', 'bulk_outbound_order_id')
            ->where('order_type', OutboundOrder::TYPE_CUSTOMER_LABEL);
    }

    public function bulkBatchOrder(): BelongsTo
    {
        return $this->belongsTo(TemuQueryCustomerLabelBatchOrder::class, 'bulk_batch_id', 'id');
    }


    /**
     * @desc 创建系统内的大宗三方上传订单
     * @return void
     * @throws LogicException
     */
    public function storeBulkOutboundOrder(): void
    {
        /** @var TemuQueryCustomerLabelBatchOrderListService $service */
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
            CustomerLabelOrderConfirmStatus::dispatch($this, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-confirm-status')->afterCommit();
        } else {
            throw new LogicException(Helper::trans('temu-query-bulk-batch-order-list.confirm-bulk-outbound-order.order-not-exist'));
        }
    }

    public function afterSort(): void
    {
        $this->bulkBatchOrder->checkSubState(self::STATE_SORTED, 'sort');
    }

    public function afterShip(): void
    {
        $this->bulkBatchOrder->checkSubState(self::STATE_SHIPPED, 'ship');
    }

    public function afterCancel(): void
    {
        $this->bulkOutboundOrder->delete();
        $this->delete();
    }
}
// @codingStandardsIgnoreEnd
