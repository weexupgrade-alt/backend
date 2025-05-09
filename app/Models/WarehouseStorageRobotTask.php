<?php

namespace App\Models;

use App\Commodity;
use App\InboundOrderStocktake;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Support\Facades\Cache;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\WarehouseStorageRobotTask
 *
 * @property WarehouseStorageTaskLog $log
 * @property Commodity $commodity
 * @property int $id
 * @property string $status
 * @property string $source_type
 * @property int $source_id
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $count
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Commodity|null $bulkCommodity
 * @property-read mixed $actions
 * @property-read mixed $area_can_stack
 * @property-read mixed $area_must_rack
 * @property-read bool $can_cancel
 * @property-read mixed $from_container
 * @property-read mixed $order_area
 * @property-read mixed $target_barcode
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class WarehouseStorageRobotTask extends WarehouseStorageTask implements Auditable
{
    use StateMachine;
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;

    protected $table = 'warehouse_storage_tasks';

    public function stateColumn()
    {
        return 'status';
    }

    public static function statusLists()
    {
        return [
            static::STATUS_DRAFT,
            static::STATUS_PICKING,
            static::STATUS_STOCKING,
            static::STATUS_ON_SHELF,
            static::STATUS_FINISHED,
            static::STATUS_CANCELED,
            static::STATUS_REJECTED,
        ];
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = static::statusLists();
        $events = [
            [
                'name' => 'start',
                'from' => [
                    static::STATUS_DRAFT,
                    static::STATUS_PICKING
                ],
                'to' => static::STATUS_PICKING,
                'before' => function () {
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
                    $lock = Commodity::banByConcurrency($this->commodity_id, $this->warehouse_id, 'startRobotTask');
                    // 生成下架方案，
                    $this->startGenerateBackLog();
                    Commodity::releaseLock($lock, $this->commodity_id, 'startRobotTask');

                    // 生成推荐储位方案
                    $this->startGenerateShelvesData();
                },
            ],
            [
                'name' => 'stock',
                'from' => static::STATUS_PICKING,
                'to' => static::STATUS_STOCKING,
            ],
            [
                'name' => 'on_shelf',
                'from' => static::STATUS_STOCKING,
                'to' => static::STATUS_ON_SHELF,
            ],
            [
                'name' => 'cancel',
                'from' => [
                    static::STATUS_DRAFT,
                    static::STATUS_PICKING,
                    static::STATUS_STOCKING,
                    static::STATUS_ON_SHELF
                ],
                'to' => static::STATUS_CANCELED,
                'before' => function () {
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
                    $this->cancel();
                },
            ],
            [
                'name' => 'finish',
                'from' => static::STATUS_ON_SHELF,
                'to' => static::STATUS_FINISHED,
                'before' => function () {
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
                    $this->finish();
                },
            ],
            [
                'name' => 'reject',
                'from' => [static::STATUS_DRAFT,static::STATUS_PICKING],
                'to' => static::STATUS_REJECTED,
                'before' => function () {
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
                    $this->reject();
                },
            ],
        ];

        $defaultState = static::STATUS_DRAFT;
        $this->createMachine($states, $defaultState, $events);
    }

    public function tryOnShelf()
    {
        // 在上架中的任务不再次变更状态
        if ($this->isState(static::STATUS_STOCKING)) {
            $this->runEvent('on_shelf');
        }
    }

    public function tryFinish()
    {
        // 已完成的任务不再次完成
        if ($this->isState(static::STATUS_FINISHED)) {
            return ;
        }
        $allStocktake = InboundOrderStocktake::where('is_robot_job', true)
                    ->where('status', InboundOrderStocktake::STATUS_FINISHED)
                    ->where('source', InboundOrderStocktake::SOURCE_TYPE_ROBOTTRANSFER)
                    ->where('source_id', $this->id)
                    ->get();
        $totalCount = 0;
        $allStocktake->each(function ($stocktake) use (&$totalCount) {
            $totalCount += $stocktake->items()->sum('put_item_count');
        });

        // 依据已有库存补不满，那么有多少补多少的原则
        // 创建的补货任务是补满的数量，backlogs中是实际能补的数量
        $finishCount = $this->backLogs()->sum('count');
        // 补货总量满足补货任务的总数
        if ($totalCount >= $finishCount) {
            Cache::lock("task_finish" . $this->id, 50)->get(function () {
                $this->runEvent('finish');
            });
        }
    }
}
