<?php

namespace App\Models;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseStorageTask extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use StateMachine;

    protected $guarded = [];

    public const STATUS_DRAFT = 'draft'; //小转大，默认先不生成下架方案，所以置为草稿，由管理员点击后生成方案

    public const STATUS_STARTING = 'starting';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_REJECTED = 'rejected';

    public const SOURCE_SCATTERED_PUT_AWAY = 'scattered_put_away'; // 零星下架
    public const SOURCE_COMMODITIES_CHANGE_TYPE = 'commodities_change_type'; //小转大
    public const SOURCE_BULK_COMMODITY_CHANGE_TYPE = 'bulk_commodity_change_type'; //大转小
    public const SOURCE_STACK_COMMODITIES_TRANSFER = 'stack_commodities_transfer';


    // 手动补货
    public const SOURCE_RACK_COMMODITIES_TRANSFER = 'rack_commodities_transfer';

    // 出库单补货
    public const SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER = 'outbound_rack_commodities_transfer';

    public function stateColumn()
    {
        return 'status';
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [
            static::STATUS_DRAFT,
            static::STATUS_STARTING,
            static::STATUS_FINISHED,
            static::STATUS_CANCELED,
            static::STATUS_REJECTED,
        ];
        $events = [
            [
                'name' => 'start',
                'from' => static::STATUS_DRAFT,
                'to' => static::STATUS_STARTING,
                'before' => function () {
                    $this->start();
                },
                'after' => function () {
                },
            ],
            [
                'name' => 'finish',
                'from' => static::STATUS_STARTING,
                'to' => static::STATUS_FINISHED,
                'before' => function () {
                    $this->finish();
                },
                'after' => function () {
                },
            ],
            [
                'name' => 'cancel',
                'from' => static::STATUS_STARTING,
                'to' => static::STATUS_CANCELED,
                'before' => function () {
                    $this->cancel();
                },
                'after' => function () {
                },
            ],
        ];

        $defaultState = static::STATUS_STARTING;
        $this->createMachine($states, $defaultState, $events);
    }

    public function log()
    {
        return $this->hasOne(WarehouseStorageTaskLog::class);
    }

    public function backLogs()
    {
        return WarehousesStorageCommoditiesBacklog::where('source_id', $this->id)->get();
    }

    public function finish()
    {
        if ($this->status != self::STATUS_STARTING) {
            throw new LogicException("任务状态不正确，当前状态为： {$this->status}");
        }
        \DB::transaction(function () {
            $backlogs = $this->backLogs();
            foreach ($backlogs as $backlog) {
                $backlog->runEvent('finish');
            }
        });
    }

    public static function generate($commodityId, $count, $warehouseId, $sourceId, $source)
    {
        $task = null;
        DB::transaction(function () use ($source, $sourceId, $commodityId, $count, $warehouseId, &$task) {
            try {
                $user = auth('admin')->user() ?
                    auth('admin')->user() : Auth::guard('web')->user();
                $task = new WarehouseStorageTask([
                    'status' => WarehouseStorageTask::STATUS_STARTING,
                    'source_type' => $source,
                    'source_id' => $sourceId,
                    'commodity_id' => $commodityId,
                    'warehouse_id' => $warehouseId,
                    'count' => $count,
                    'user_id' => $user->id,
                ]);
                $task->save();
                WarehousesStorageCommoditiesBacklog::generate(
                    $commodityId,
                    $warehouseId,
                    $count,
                    $task->id,
                    $source,
                );
            } catch (\Exception $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
        return $task;
    }

    public function cancel()
    {
        if ($this->status != self::STATUS_STARTING) {
            throw new LogicException("任务状态不正确，当前状态为： {$this->status}");
        }
        \DB::transaction(function () {
            $backlogs = $this->backLogs();
            foreach ($backlogs as $backlog) {
                $backlog->runEvent('cancel');
            }
        });
    }

    /**
     * start 的时候，生成下架方案
     */
    public function start()
    {
        \DB::transaction(function () {
            WarehousesStorageCommoditiesBacklog::generate(
                $this->commodity_id,
                $this->warehouse_id,
                $this->count,
                $this->id,
                $this->source_type
            );
        });
    }
}
