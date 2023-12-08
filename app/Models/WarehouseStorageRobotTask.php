<?php

namespace App\Models;

use App\Commodity;
use App\Traits\StateMachine;
use App\WarehouseEntriesStocktake;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Support\Facades\Cache;
use App\Services\Lock\SimpleRoughLock;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property WarehouseStorageTaskLog $log
 * @property Commodity $commodity
 */
class WarehouseStorageRobotTask extends WarehouseStorageTask implements Auditable
{
    use StateMachine;
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;

    protected $table = 'warehouse_storage_tasks';

    public const STATUS_PICKING = 'picking'; //机器人补货一阶段，密集区拿货
    public const STATUS_STOCKING = 'stocking'; // 机器人补货二阶段，清点
    public const STATUS_ON_SHELF = 'on_shelf'; // 机器人补货三阶段，上架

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
                    $lock = Commodity::banByConcurrency($this->commodity_id, $this->warehouse_id);
                    // 生成下架方案，
                    $this->startGenerateBackLog();
                    $lock->forceRelease();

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
        $allStocktake = WarehouseEntriesStocktake::where('is_robot_job', true)
                    ->where('status', WarehouseEntriesStocktake::STATUS_FINISHED)
                    ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER)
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
