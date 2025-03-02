<?php

namespace App;

use App\Services\Charge\Manager\ReturnPlanEntryBoxManager;
use App\Traits\CurrencyStorage;
use App\Traits\HasPriceTable;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use DB;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ReturnPlanEntryBox
 *
 * @property ReturnPlanEntry $entry
 * @property int $id
 * @property string $boxId
 * @property int $entry_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $trackingNumber
 * @property int|null $container_id
 * @property string|null $state
 * @property array|null $price_table
 * @property bool $is_inbound_first
 * @property string $currency 多币种参数
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read \App\WarehouseStorage|null $container
 * @property-read mixed $addtion_price_table
 * @property-read mixed $total_items_amount
 * @property-read mixed $user_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBoxItem[] $items
 * @property-read int|null $items_count
 * @property-write mixed $tracking_number
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageBox[] $storageTrackings
 * @property-read int|null $storage_trackings_count
 */
class ReturnPlanEntryBox extends InboundOrderBox implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use HasPriceTable;
    use HasSnowflakePrimary;
    use CurrencyStorage;
    use SoftDeletes;

    private $chargeManager = null;
    public $unExistsBarcodes = [];

    public const STATE_WAIT = 'waiting_check';

    public const STATE_STOCKTAKE = 'stock_take'; // 已清点

    public const STATE_CHECKED = 'checked';

    protected $fillable = ['boxId', 'trackingNumber', 'state', 'price_table'];
    protected $appends = ['total_items_amount'];

    protected $casts = [
        'price_table' => 'array',
    ];

    public static $rules = [
        'trackingNumber' => 'required|unique:return_plan_entry_boxes',
    ];

    //由于父类里指定了$table，所以子类需要重写$table
    protected $table = 'return_plan_entry_boxes';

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
                'from' => [static::STATE_WAIT, static::STATE_STOCKTAKE],
                'to' => static::STATE_CHECKED,
                'after' => function () {
                },
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            /** @phpstan-ignore-next-line */
            $this->entry?->entryId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function getUserIdAttribute()
    {
        return $this->entry->user_id;
    }
    public function container()
    {
        return $this->belongsTo(WarehouseStorage::class, 'container_id');
    }

    public function items()
    {
        return $this->hasMany(ReturnPlanEntryBoxItem::class, 'box_id');
    }

    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new ReturnPlanEntryBoxManager($this);
        }
        return $this->chargeManager;
    }

    public function entry()
    {
        return $this->belongsTo(ReturnPlanEntry::class, 'entry_id');
    }

    /**
     * @deprecated
     */
    public function storageTrackings()
    {
        \App\Helper::deprecatedLog('ReturnPlanEntryBox::storageTrackings');
        return $this->hasMany(
            WarehouseStorageBox::class,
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

    /**
     * @return bool
     * @deprecated
     */
    public function canCheck()
    {
        \App\Helper::deprecatedLog('ReturnPlanEntryBox::canCheck');
        return $this->state == static::STATE_WAIT;
    }

    /**
     * @deprecated
     */
    public function isCheckRepair()
    {
        \App\Helper::deprecatedLog('ReturnPlanEntryBox::isCheckRepair');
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
            $this->savePriceTable();
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta([
                'warehouse_id' => $this->entry->warehouse_id,
                'is_inbound_first' => $this->is_inbound_first,
            ]);
            $chargeManager->doCharge();
            $this->performCheck();
            MessageHelper::createReturnPlanProcessedMessage($this->entry->user_id, $this->entry->entryId, $this->entry->warehouse_id);
        });
    }

    public function chargeItems()
    {
        return $this->getChargeManager()->chargeItemsSelected();
    }

    //保存价格表
    public function savePriceTable()
    {
        $this->price_table = $this->getPriceTable();
        $this->save();
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entry->entryId;
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        self::creating(function ($model) {
            $model->state = self::STATE_WAIT;
        });
    }
}
