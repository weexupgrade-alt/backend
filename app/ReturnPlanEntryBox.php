<?php

namespace App;

use DB;
use App\Traits\StateMachine;
use App\Traits\HasPriceTable;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\IChargeable;
use App\Services\Charge\Manager\ChargeManager;

/**
 * App\ReturnPlanEntryBox
 *
 * @property int $id
 * @property string $boxId
 * @property int $entry_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $trackingNumber
 * @property int|null $container_id
 * @property string|null $state
 * @property array|null $price_table
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read \App\BulkWarehouseStorage|null $container
 * @property-read \App\ReturnPlanEntry $entry
 * @property-read mixed $addtion_price_table
 * @property-read mixed $total_items_amount
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBoxItem[] $items
 * @property-read int|null $items_count
 * @property-write mixed $tracking_number
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkStorageBox[] $storageTrackings
 * @property-read int|null $storage_trackings_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox whereBoxId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox whereContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox wherePriceTable($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox whereTrackingNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBox whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class ReturnPlanEntryBox extends WarehouseEntryBox implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use StateMachine, HasPriceTable;

    private $chargeManager = null;
    public $unExistsBarcodes = [];

    const STATE_WAIT = 'waiting_check';
    const STATE_CHECKED = 'checked';

    protected $fillable = ['boxId', 'trackingNumber', 'state', 'price_table'];
    protected $appends = ['total_items_amount'];

    protected $casts = [
        'price_table' => 'array',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_WAIT, //等待清点
            static::STATE_CHECKED, //已清点
        ];

        $defaultState = static::STATE_WAIT;

        $events = [
            [
                'name' => 'waiting_revert',
                'from' => static::STATE_CHECKED,
                'to' => static::STATE_WAIT,
                'after' => function () {
                    $this->tryRevertEntry();
                },
            ],
            [
                'name' => 'check',
                'from' => static::STATE_WAIT,
                'to' => static::STATE_CHECKED,
                'after' => function () {},
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function container()
    {
        return $this->belongsTo(BulkWarehouseStorage::class, 'container_id');
    }

    public function items()
    {
        return $this->hasMany(ReturnPlanEntryBoxItem::class, 'box_id');
    }

    public function entry()
    {
        return $this->belongsTo(ReturnPlanEntry::class, 'entry_id');
    }

    public function storageTrackings()
    {
        return $this->hasMany(
            BulkStorageBox::class,
            'tracking_no',
            'trackingNumber'
        );
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function getTotalItemsAmountAttribute()
    {
        return $this->items->reduce(function ($carry, $item) {
            return $carry + $item->count;
        }, 0);
    }

    public function setTrackingNumberAttribute($value)
    {
        $this->attributes['trackingNumber'] = trim(
            str_replace("\xc2\xa0", '', $value)
        );
    }

    public function canCheck()
    {
        return $this->state == static::STATE_WAIT;
    }

    public function isCheckRepair()
    {
        return $this->entry && $this->entry->is_check_repair;
    }

    // 当前 box 是同一个 entry 下最后一个 revert 到 STATE_WAIT 状态的
    public function isLastRevertBox()
    {
        return self::where('entry_id', $this->entry_id)
            ->where('state', '!=', static::STATE_WAIT)
            ->count() == 0;
    }

    public function tryRevertEntry()
    {
        if (
            $this->isLastRevertBox() &&
            $this->entry->canRunEvent('confirm_revert')
        ) {
            $this->entry->runEvent('confirm_revert');
        }

        if (
            !$this->isLastRevertBox() &&
            $this->entry->canRunEvent('checking_revert')
        ) {
            $this->entry->runEvent('checking_revert');
        }
    }

    // 完成检查 退仓计划及其下tracking和货物
    public function performCheck($containerId = null)
    {
        DB::transaction(function () use ($containerId) {
            if ($containerId) {
                $this->container_id = $containerId;
                $this->save();
            }

            if ($this->canRunEvent('check')) {
                $this->runEvent('check');
            }

            $this->entry->performCheck();
        });
    }

    public function charge()
    {
        \DB::transaction(function () {
            try {
                if ($this->isCheckRepair()) {
                    $this->savePriceTable();
                }

                $chargeManager = $this->getChargeManager();
                $chargeManager->doCharge(
                    ChargeManager::CHARGE_TERM_AT_ONCE,
                    true
                );
            } catch (UserStatementException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
    }

    //保存价格表
    public function savePriceTable()
    {
        $this->price_table = $this->getPriceTable();
        $this->save();
    }

    public function chargeItems()
    {
        return $this->getChargeManager()->chargeItemsSelected();
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if ($this->chargeManager) {
            return $this->chargeManager;
        }

        if ($this->isCheckRepair()) {
            $this->chargeManager = new Services\Charge\Manager\ReturnPlanCheckRepairManager(
                $this
            );
        } else {
            $this->chargeManager = new Services\Charge\Manager\ReturnPlanEntryBoxManager(
                $this
            );
        }

        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entry->entryId;
    }

    public function deduceMessage()
    {
        if ($this->isCheckRepair()) {
            return '维修检测' .
                $this->getOrderId() .
                '扣费, Tracking: ' .
                $this->trackingNumber;
        }
        return '退仓计划' . $this->getOrderId() . '扣费';
    }

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->state = self::STATE_WAIT;
        });
    }
}
