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
                'after' => function () {
                },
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
