<?php

namespace App\Models\Temu;

use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryEntryService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\Temu\TemuQueryEntries
 *
 * @property int $id
 * @property string $stock_apply_sn 备货单号，主键
 * @property string $cw_provider_code 服务商code
 * @property string $cw_provider_name 服务商名称
 * @property string|null $cw_app_key 合作仓仓库的授权 key
 * @property string $cw_access_token 合作仓仓库的授权 token
 * @property string $platform 备平台,默认Temu
 * @property string $cw_warehouse_code 合作仓仓库的代码
 * @property string $cw_warehouse_name 合作仓仓库的名称
 * @property int $expect_finish_ts 预期送到海外仓时间，秒级时间戳
 * @property bool $require_pick_up_service 是否需要提货服务
 * @property string|null $pick_up_address 提货地址
 * @property string|null $container_no 集装箱柜号，当状态为离港时必传
 * @property string|null $remark 备注
 * @property string $state 备货单跟进状态
 * @property string $entryable_type 关联订单类型
 * @property int $entryable_id 关联订单id
 * @property int $user_id 关联用户id
 * @property int $warehouse_id 关联仓库id
 * @property-read mixed $status
 * @property string|null $interface_type
 * @property string|null $source_app_key
 * @property string|null $target_app_key
 * @property string|null $scene_id
 * @property string|null $sign
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Model|\Eloquent $entry
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Temu\TemuQueryEntryItems[] $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class TemuQueryEntries extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use AuditableTrait;
    use SoftDeletes;
    use StateMachine;

    public const STATE_DRAFT = 'draft';
    public const STATE_ACCEPTED = 'accepted'; // 100 服务商已接单
    public const STATE_AUDIT_FAILED = 'audit_failed'; // 101 审核异常
    public const STATE_AUDIT_PASS = 'audit_pass'; // 102 审核通过
    public const STATE_DOMESTIC_PICKED = 'domestic_picked'; // 103 国内仓收货(含收货异常)
    public const STATE_DOMESTIC_SHIPPED = 'domestic_shipped'; // 104 国内仓发运
    public const STATE_ORIGIN_DEPARTURE = 'origin_departure'; // 105 始发国离港
    public const STATE_DESTINATION_ARRIVED = 'destination_arrived'; // 106 目的国到港
    public const STATE_CUSTOM_CLEARED = 'custom_cleared'; // 107 清关完成(含清关异常)
    public const STATE_WAREHOUSE_ARRIVED = 'warehouse_arrived'; // 108 到达海外仓
    public const STATE_FINISHED = 'finished'; // 109 备货完成

    protected $fillable = [
        'warehouse_id',
        'user_id',
        'stock_apply_sn',
        'cw_provider_code',
        'cw_provider_name',
        'platform',
        'cw_app_key',
        'cw_access_token',
        'cw_warehouse_code',
        'cw_warehouse_name',
        'expect_finish_ts',
        'require_pick_up_service',
        'pick_up_address',
        'container_no',
        'remark',
        'entryable_type',
        'entryable_id',
        'state',
        'interface_type',
        'source_app_key',
        'target_app_key',
        'scene',
    ];

    protected $appends = [
        'status'
    ];

    public static function getStatesList(): array
    {
        return [
            self::STATE_DRAFT,
            self::STATE_ACCEPTED,
            self::STATE_AUDIT_FAILED,
            self::STATE_AUDIT_PASS,
            self::STATE_DOMESTIC_PICKED,
            self::STATE_DOMESTIC_SHIPPED,
            self::STATE_ORIGIN_DEPARTURE,
            self::STATE_DESTINATION_ARRIVED,
            self::STATE_CUSTOM_CLEARED,
            self::STATE_WAREHOUSE_ARRIVED,
            self::STATE_FINISHED,
        ];
    }

    public static function getStateMapCode($state): int
    {
        $map = [
            self::STATE_ACCEPTED => 100,
            self::STATE_AUDIT_FAILED => 101,
            self::STATE_AUDIT_PASS => 102,
            self::STATE_DOMESTIC_PICKED => 103,
            self::STATE_DOMESTIC_SHIPPED => 104,
            self::STATE_ORIGIN_DEPARTURE => 105,
            self::STATE_DESTINATION_ARRIVED => 106,
            self::STATE_CUSTOM_CLEARED => 107,
            self::STATE_WAREHOUSE_ARRIVED => 108,
            self::STATE_FINISHED => 109,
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
                'before' => function () {
                    $this->storeWarehouseEntry();
                },
                'after' => function () {
                    $this->afterAccept();
                }
            ],
            [
                'name' => 'confirm_shipping',
                'from' => static::STATE_ACCEPTED,
                'to' => static::STATE_DOMESTIC_SHIPPED,
                'after' => function () {
                }
            ],
            [
                'name' => 'reserve',
                'from' => static::STATE_DOMESTIC_SHIPPED,
                'to' => static::STATE_WAREHOUSE_ARRIVED,
                'after' => function () {
                }
            ],
            [
                'name' => 'finish',
                'from' => [static::STATE_DOMESTIC_SHIPPED,static::STATE_WAREHOUSE_ARRIVED],
                'to' => static::STATE_FINISHED,
                'after' => function () {
                }
            ],
        ];

        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }

    public function getStatusAttribute(): int
    {
        return self::getStateMapCode($this->currentState());
    }

    public function items(): HasMany
    {
        return $this->hasMany(TemuQueryEntryItems::class, 'query_entry_id');
    }

    public function entry(): morphTo
    {
        return $this->morphTo('entryable');
    }

    /**
     * 将业务数据存储为头程单
     */
    public function storeWarehouseEntry(): void
    {
        /**
         * @var TemuQueryEntryService $service
         */
        $service = TemuService::getService(self::class);
        $service->storeWarehouseEntry($this);
    }
    /**
     * 执行关联入库单事件
     */
    public function afterAccept()
    {
        if ($this->entry) { /** @phpstan-ignore-line */
            $this->entry->runEvent('confirm'); /** @phpstan-ignore-line */
        }
    }
}
