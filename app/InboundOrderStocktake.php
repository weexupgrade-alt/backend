<?php

namespace App;

use App\Models\InboundOrderStocktakeBox;
use App\Services\Business\Inventory\StockTakeManager\BulkWarehouseEntriesTransportStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\ReturnOrderStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\ReturnPlanStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\RobotBulkWarehouseEntriesNonTransportStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\RobotTransferStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\RobotWarehouseEntriesStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\WarehouseEntriesStockTakeManager;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\InboundOrderStocktake
 *
 * @property Collection $items
 * @property Collection $boxes
 * @property string $container_standard
 * @property bool $has_live_unloading_charge
 * @property string $status
 * @property ReturnPlanEntryBox $returnBox
 * @property string $state
 * @property int $id
 * @property int $source_id 来源ID
 * @property string $source 来源（头程/退件）
 * @property int $user_id 用户ID
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property bool $is_robot_job 是否是机器人作业
 * @property bool $is_transport 是否转运
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $load_type 整柜装载类型
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read int|null $boxes_count
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class InboundOrderStocktake extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use StateMachine;
    use SoftDeletes;

    // old-model-name = WarehouseEntriesStocktake
    // old-table-name = warehouse_entries_stocktake
    protected $table = 'inbound_order_stocktakes';

    // 来源
    public const SOURCE_TYPE_WAREHOUSE_ENTRIES = 'entries';
    public const SOURCE_TYPE_RETURN_ORDER = 'return';
    public const SOURCE_TYPE_BULK_ENTRIES_TRANSPORT = 'bulk_entries_transport';
    public const SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT = 'bulk_entries_non_transport';
    public const SOURCE_TYPE_RETURN_PLAN = 'return_plan';
    public const SOURCE_TYPE_ROBOTTRANSFER = 'robottransfer';

    // 状态
    public const STATUS_WAIT_PUT = 'wait_put'; // 等待上架
    public const STATUS_WAIT_PRINT = 'wait_print'; // 等待打印
    public const STATUS_PRINTED = 'printed'; // 已打印清单
    public const STATUS_FINISHED = 'finished'; // 已上架
    public const STATUS_CANCELED = 'canceled'; // 已取消
    public const STATUS_REJECTED = 'rejected'; // 已取消

    public static function canDeleteState()
    {
        return [
            self::STATUS_WAIT_PUT,
            self::STATUS_WAIT_PRINT,
            self::STATUS_PRINTED,
        ];
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            self::STATUS_WAIT_PUT, // 等待上架
            self::STATUS_WAIT_PRINT, // 等待打印
            self::STATUS_PRINTED, // 已打印清单
            self::STATUS_FINISHED, // 已上架
        ];

        $defaultState = static::STATUS_WAIT_PUT;

        $events = [
            [
                'name' => 'wait_put', // 从等待上架到等待打印， 点击确认上架的时候变更此状态
                'from' => [
                    self::STATUS_WAIT_PUT,
                    self::STATUS_WAIT_PRINT
                ],
                'to' => self::STATUS_WAIT_PRINT,
            ],
            [
                'name' => 'print', // 打印推荐储位清单，进行状态变更
                'from' => [
                    self::STATUS_WAIT_PRINT,
                    self::STATUS_PRINTED,
                ],
                'to' => self::STATUS_PRINTED,
            ],
            [
                'name' => 'finished', // 上架完成后，清点单状态改为已上架
                'from' => [
                    self::STATUS_WAIT_PUT,
                    self::STATUS_PRINTED,
                    self::STATUS_WAIT_PRINT,
                    self::STATUS_FINISHED,
                ],
                'to' => self::STATUS_FINISHED,
            ],
            [
                'name' => 'reject', // 机器人任务拒绝后，对应的清点单状态改为已拒绝
                'from' => self::STATUS_WAIT_PUT,
                'to' => self::STATUS_REJECTED,
            ],
            [
                'name' => 'cancel', // 机器人任务取消后，对应的清点单状态改为已取消
                'from' => [
                    self::STATUS_WAIT_PUT,
                    self::STATUS_PRINTED,
                    self::STATUS_WAIT_PRINT,
                ],
                'to' => self::STATUS_CANCELED,
            ]
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    /**
     * 获取清点中的状态
     * @return array
     */
    public static function getStockingStatus()
    {
        return [
            self::STATUS_WAIT_PUT,
            self::STATUS_WAIT_PRINT,
            self::STATUS_PRINTED,
        ];
    }

    /**
     * 头程的所有来源
     * @return string[]
     */
    public static function getEntrySourceList(): array
    {
        return [
            self::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            self::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            self::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
        ];
    }

    public static function getSourceList()
    {
        return [
            self::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            self::SOURCE_TYPE_RETURN_ORDER,
            self::SOURCE_TYPE_ROBOTTRANSFER,
            self::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            self::SOURCE_TYPE_RETURN_PLAN,
            self::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
        ];
    }

    /**
     * 获取对应的清点管理函数
     * @param $sourceType
     * @return string|void
     */
    public static function getStockTakeManager($sourceType)
    {
        switch ($sourceType) {
            case self::SOURCE_TYPE_RETURN_ORDER:
                return ReturnOrderStockTakeManager::class;
            case self::SOURCE_TYPE_WAREHOUSE_ENTRIES:
            case self::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT:
                return WarehouseEntriesStockTakeManager::class;
            case self::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT:
                return BulkWarehouseEntriesTransportStockTakeManager::class;
            case self::SOURCE_TYPE_RETURN_PLAN:
                return ReturnPlanStockTakeManager::class;
        }
    }

    /**
     * 获取对应的机器人清点管理函数
     * @param $sourceType
     * @return string|void
     */
    public static function getRobotStockTakeManager($sourceType)
    {
        switch ($sourceType) {
            case self::SOURCE_TYPE_WAREHOUSE_ENTRIES:
                return RobotWarehouseEntriesStockTakeManager::class;
            case self::SOURCE_TYPE_ROBOTTRANSFER:
                return RobotTransferStockTakeManager::class;
            case self::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT:
                return RobotBulkWarehouseEntriesNonTransportStockTakeManager::class;
        }
    }

    public function stateColumn()
    {
        return 'status';
    }

    /**
     * 清点单明细
     * HasMany<BulkOutboundOrderDeliveryItem>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InboundOrderStocktakeItem::class, 'stocktake_id');
    }

    public function boxes()
    {
        return $this->hasMany(InboundOrderStocktakeBox::class, 'stocktake_id');
    }

    public static function boot()
    {
        parent::boot();
    }
}
