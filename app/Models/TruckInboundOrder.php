<?php

namespace App\Models;

use App\ChargeDetail;
use App\Exceptions\LogicException;
use App\Helper;
use App\Incrementer;
use App\Services\Business\Charge\Manager\TruckInboundOrderManager;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\User;
use App\Warehouse;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\TruckInboundOrder
 *
 * @property int $id
 * @property string $inbound_sn
 * @property string $state
 * @property string $inbound_type 来货方式:快递、散卡/散柜、整柜
 * @property string|null $container_number 柜号
 * @property string|null $container_standard 柜型
 * @property int $user_id
 * @property int $warehouse_id
 * @property \Illuminate\Support\Carbon|null $plan_shipping_time 计划入库时间
 * @property \Illuminate\Support\Carbon|null $actual_shipping_time 入库时间
 * @property \Illuminate\Support\Carbon|null $finish_time 完成时间
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property array|null $charge_table
 * @property array|null $saved_charges 提交库内操作单的当下时间的费用信息
 * @property string $currency 多币种参数
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $tracking_number
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\TruckOutboundOrder[] $outboundOrders
 * @property-read int|null $outbound_orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read User $user
 */
class TruckInboundOrder extends Model implements Auditable
{
    use AuditableTrait;
    use StateMachine;
    use HasSnowflakePrimary;
    use CurrencyStorage;
    use SoftDeletes;

    public const STATE_DRAFT = 'draft';
    public const STATE_SUBMITTED = 'submitted';
    public const STATE_PROCESSING = 'processing';
    public const STATE_FINISHED = 'finished';
    public const STATE_UNCHARGED = 'uncharged';

    public const TYPE_EXPRESS = 'express';  // 快递
    public const TYPE_PARTLY = 'partly';  // 散卡、散柜
    public const TYPE_FULL = 'full'; // 整柜

    public const INBOUND_ORDER_PREFIX = 'TI';

    protected $chargeManager;

    protected $appends = ['tracking_number'];

    protected $fillable = [
        'inbound_type',
        'container_number',
        'warehouse_id',
        'user_id',
        'plan_shipping_time',
        'actual_shipping_time',
    ];
    protected $casts = [
        'saved_charges' => 'array',
        'charge_table' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'plan_shipping_time' => 'datetime',
        'actual_shipping_time' => 'datetime',
        'finish_time' => 'datetime',
    ];
    public static $rules = [
        'inbound_type' => 'required|string|in:express,partly,full',
        'container_number' => 'nullable|string',
        'warehouse_id' => 'required|numeric|gt:0',
        'user_id' => 'numeric|gte:80000',
        'plan_shipping_time' => 'nullable|date',
        'actual_shipping_time' => 'nullable|date|after_or_equal:plan_shipping_time|before_or_equal:now',
        'finish_time' => 'nullable|date|after_or_equal:actual_shipping_time',
        'outbound_orders' => 'array',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [
            self::STATE_DRAFT,
            self::STATE_SUBMITTED,
            self::STATE_PROCESSING,
            self::STATE_FINISHED,
        ];
        $events = [
            [
                'name' => 'submit' ,
                'from' => self::STATE_DRAFT,
                'to' => self::STATE_SUBMITTED,
                'before' => function () {
                    $this->canRunSubmitEvent();
                    $this->saveDefaultCharges();
                    $this->submitSubOrders();
                }
            ],
            [
                'name' => 'process',
                'from' => self::STATE_SUBMITTED,
                'to' => self::STATE_PROCESSING,
            ],
            [
                'name' => 'uncharge',
                'from' => self::STATE_PROCESSING,
                'to' => self::STATE_UNCHARGED,
            ],
            [
                'name' => 'finish' ,
                'from' => [self::STATE_PROCESSING,self::STATE_UNCHARGED],
                'to' => self::STATE_FINISHED,
                'before' => function () {
                    $this->charge();
                }
            ],
        ];

        $this->createMachine($states, self::STATE_DRAFT, $events);
    }
    protected static function booted()
    {
        static::creating(
            function ($model) {
                $model->inbound_sn = self::generateSN($model->user_id);
                $warehouse = Warehouse::find($model->warehouse_id);
                if (!$warehouse || $warehouse->has_truck_service === false) {
                    throw new LogicException(Helper::trans('truck-inbound-order.booted.warehouse-not-support-truck'));
                }
                if (
                    $model->inbound_type === self::TYPE_FULL
                    && !preg_match("/^[a-zA-Z]{4}\d{7}$/", $model->container_number)
                ) {
                    throw new LogicException(Helper::trans('truck-inbound-order.booted.invalid-container-number'));
                }
                if (
                    !empty($model->container_number)
                    && self::where('container_number', $model->container_number)->count() > 0
                ) {
                    throw new LogicException(Helper::trans('truck-inbound-order.booted.duplicate-container-number'));
                }
            }
        );
        self::currencyBoot();
    }

    protected function saveDefaultCharges()
    {
        $this->saved_charges = $this->getDefaultChargeItems();
        $this->save();
    }
    public function isFinished()
    {
        $state = $this->currentState();
        return ($state === self::STATE_FINISHED || $state === self::STATE_UNCHARGED);
    }

    public function checkFinish()
    {
        // 检查母单下的所有子单是否完成，或被跳过
        if ($this->currentState() != self::STATE_FINISHED) {
            $outboundCount = count($this->outboundOrders);
            $allFinished =  $outboundCount > 0;
            $pausedCount = 0;
            foreach ($this->outboundOrders as $order) {
                if ($order->currentState() != TruckOutboundOrder::STATE_FINISHED) {
                    if ($order->currentState() == TruckOutboundOrder::STATE_PAUSED) {
                        $pausedCount++;
                    } else {
                        $allFinished = false;
                        break;
                    }
                }
            }
            if ($allFinished && $outboundCount > $pausedCount) { //若全部暂停，则不完成母单
                $this->runEvent('finish');
            }
        }
    }
    public function canRunSubmitEvent()
    {
        if (
            !empty($this->container_number)
            && self::where('container_number', $this->container_number)->count() > 1
        ) {
            // 包含自己在内，如果重复应大于 1
            throw new LogicException(Helper::trans('truck-inbound-order.booted.duplicate-container-number'));
        }
        if (
            $this->inbound_type === self::TYPE_FULL
            && !preg_match("/^[a-zA-Z]{4}\d{7}$/", $this->container_number)
        ) {
            throw new LogicException(Helper::trans('truck-inbound-order.booted.invalid-container-number'));
        }
        if (count($this->outboundOrders) < 1) {
            throw new LogicException(Helper::trans('truck-inbound-order.can-run-submit-event.empty-order'));
        }
    }
    public function submitSubOrders()
    {
        DB::transaction(
            function () {
                foreach ($this->outboundOrders as $order) {
                    $order->checkValid(); // 校验操作条目是否可以提交
                    $order->runEvent('submit');
                }
            }
        );
    }
    public function getPrice()
    {
        $chargeTable = $this->getChargeTable();
        $sum = '0';
        foreach ($chargeTable as $charge) {
            if (isset($charge['final_price'])) {
                $sum = bcadd((string)$charge['final_price'], $sum, 2);
            }
        }
        return round($sum, 2);
    }
    public function getDefaultChargeItems()
    {
        if (is_null($this->currentState()) || $this->isState(self::STATE_DRAFT)) {
            $config = config('truck_outbound_charge');
            if (!isset($config[$this->warehouse_id])) {
                throw new LogicException(Helper::trans('truck-inbound-order.get-default-charge-items.warehouse-not-configured', ['warehouse_id' => $this->warehouse_id]));
            }
            $defaultItems = $config[$this->warehouse_id];
            $userService = app('user_panel');
            $configItems = $userService->getTruckChargesWithDefault($defaultItems, $this->user_id, $this->warehouse_id, 'truck_outbound');
            return empty($configItems) ? $defaultItems : $configItems;
        }
        if (empty($this->saved_charges)) {
            throw new LogicException(Helper::trans('truck-inbound-order.get-default-charge-items.charge-table-error'));
        }
        return $this->saved_charges;
    }
    public function getUnloadingChargeName()
    {
        return TruckInboundOrderManager::getChargeName('CHARGE_NAME_UNLOADING', 'name');
    }
    public function getUnloadingChargeItem()
    {
        foreach ($this->getDefaultChargeItems() as $item) {
            if ($item['name'] == $this->getUnloadingChargeName()) {
                $ret = $item;
                $ret['amount'] = 1;
                $ret['final_price'] = $item['price'];
                return $ret;
            }
        }
            throw new LogicException(Helper::trans('truck-inbound-order.get-unloading-charge-item.failed'));
    }
    public function getChargeTable()
    {
        $chargeTable = [];
        $chargeTable[] = $this->getUnloadingChargeItem();
        foreach ($this->outboundOrders as $outbound) {
            if ($outbound->currentState() == TruckOutboundOrder::STATE_PAUSED) {
                continue;
            }
            $details = $outbound->charge_table;
            if (empty($details)) {
                throw new LogicException(Helper::trans('truck-inbound-order.get-charge-table.empty-charge-items', ['outbound_sn' => $outbound->outbound_sn]));
            }
            $chargeTable = array_merge($chargeTable, $details);
        }
        $this->charge_table = $chargeTable;
        $this->save();
        return $this->charge_table;
    }

    public static function generateSN($userId)
    {
        $today = date('ymd');
        $namespace = 'truck_inbound_order' . $userId . $today;
        $padLength = Incrementer::padLength(3);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);

        return self::INBOUND_ORDER_PREFIX . $userId . $today . $id;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
    public function outboundOrders()
    {
        return $this->hasMany(TruckOutboundOrder::class, 'inbound_id')->orderBy('outbound_sn');
    }
    public function getTrackingNumberAttribute()
    {
        return $this->container_number;
    }
    public function getOrderId()
    {
        return (string)$this->inbound_sn;
    }
    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new TruckInboundOrderManager($this);
        }
        return $this->chargeManager;
    }
    public function charge()
    {
        try {
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $this->warehouse_id]);
            $chargeManager->doCharge();
        } catch (Exception $e) {
            Helper::writeLog('truck-service-error', $e->getMessage());
            throw $e;
        } finally {
            if ($this->currentState() == self::STATE_PROCESSING) {
                $this->runEvent('uncharge');
            }
        }
    }
}
