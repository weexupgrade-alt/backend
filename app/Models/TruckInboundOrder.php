<?php

namespace App\Models;

use App\User;
use App\Warehouse;
use Carbon\Carbon;
use App\Incrementer;
use App\Traits\StateMachine;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\DB;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\UserPanel\UserPanelService;
use OwenIt\Auditing\Auditable as AuditableTrait;

class TruckInboundOrder extends Model implements Auditable
{
    use AuditableTrait;
    use StateMachine;
    use HasSnowflakePrimary;

    public const STATE_DRAFT = 'draft';
    public const STATE_SUBMITTED = 'submitted';
    public const STATE_PROCESSING = 'processing';
    public const STATE_FINISHED = 'finished';
    public const STATE_UNCHARGED = 'uncharged';

    public const TYPE_EXPRESS = 'express';  // 快递
    public const TYPE_PARTLY = 'partly';  // 散卡、散柜
    public const TYPE_FULL = 'full'; // 整柜

    public const INBOUND_ORDER_PREFIX = 'TI';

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
        'charge_details' => 'array',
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
        'truck_unloading' => 'nullable|numeric',
        'user_id' => 'numeric|gte:80000',
        'plan_shipping_time' => 'nullable|date',
        'actual_shipping_time' => 'nullable|date|after_or_equal:plan_shipping_time',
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
                'name'=>'submit' ,
                'from' => self::STATE_DRAFT,
                'to' => self::STATE_SUBMITTED,
                'before' => function () {
                    if (!empty($this->container_number) &&
                        self::where('container_number', $this->container_number)->count() > 1
                    ) {
                        // 包含自己在内，如果重复应大于 1
                        throw new LogicException("填写的柜号/运单号在系统中重复");
                    }
                    if ($this->inbound_type === self::TYPE_FULL &&
                        !preg_match("/^[a-zA-Z]{4}\d{7}$/", $this->container_number)
                    ) {
                        throw new LogicException("填写的柜号不正确");
                    }
                    if (count($this->outboundOrders)< 1) {
                        throw new LogicException("不能提交空的库内操作单");
                    }
                    DB::transaction(function () {
                        foreach ($this->outboundOrders as $order) {
                            $order->checkValid(); // 校验操作条目是否可以提交
                            $order->runEvent('submit');
                        }
                    });
                }
            ],
            [
                'name' => 'process',
                'from'=> self::STATE_SUBMITTED,
                'to' => self::STATE_PROCESSING,
            ],
            [
                'name' => 'uncharge',
                'from'=> self::STATE_PROCESSING,
                'to' => self::STATE_UNCHARGED,
            ],
            [
                'name' => 'finish' ,
                'from' => [self::STATE_PROCESSING,self::STATE_UNCHARGED],
                'to' => self::STATE_FINISHED,
                'before' => function () {
                    try {
                        $this->getUser()->deduceBalance(
                            $this->warehouse_id,
                            UserPanelService::CHARGE_MODE_ONCE,
                            $this->formInvoice(),
                            $this->getPrice(),
                            $this->formChargeDetail(),
                            (string)$this->inbound_sn,
                            (string)$this->id,
                            $this->charge_details
                        );
                    } catch (LogicException $e) {
                        throw $e;
                    } finally {
                        if ($this->currentState() == self::STATE_PROCESSING) {
                            $this->runEvent('uncharge');
                        }
                    }
                }
            ],
        ];

        $this->createMachine($states, self::STATE_DRAFT, $events);
    }
    protected static function booted()
    {
        static::creating(function ($model) {
            $model->inbound_sn = self::generateSN($model->user_id);
            $warehouse = Warehouse::find($model->warehouse_id);
            if (!$warehouse || $warehouse->has_truck_service === false) {
                throw new LogicException("选择的仓库不支持卡车业务");
            }
            if ($model->inbound_type === self::TYPE_FULL &&
             !preg_match("/^[a-zA-Z]{4}\d{7}$/", $model->container_number)) {
                throw new LogicException("填写的柜号不正确");
            }
            if (!empty($model->container_number) &&
                self::where('container_number', $model->container_number)->count() > 0) {
                throw new LogicException("填写的柜号/运单号在系统中重复");
            }
        });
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
            $outbound_count = count($this->outboundOrders);
            $all_finished =  $outbound_count > 0;
            $paused_count = 0;
            foreach ($this->outboundOrders as $order) {
                if ($order->currentState() != TruckOutboundOrder::STATE_FINISHED) {
                    if ($order->currentState() == TruckOutboundOrder::STATE_PAUSED) {
                        $paused_count++;
                    } else {
                        $all_finished = false;
                        break;
                    }
                }
            }
            if ($all_finished && $outbound_count > $paused_count) { //若全部暂停，则不完成母单
                $this->runEvent('finish');
            }
        }
    }

    public function getPrice()
    {
        $charge_details = $this->getChargeDetails();
        $sum = '0';
        foreach ($charge_details as $charge) {
            $sum = bcadd((string)$charge['final'], $sum, 2);
        }
        return round($sum, 2);
    }
    public function getTruckUnloading()
    {
        if (floatval($this->truck_unloading) <= 0) {
            throw new LogicException("卸柜费不能为空");
        }
        $truck_unloading = round($this->truck_unloading, 2);
        return [
            'name' => 'TRUCK_UNLOADING',
            'cn' => '卸柜费',
            'price' => $truck_unloading,
            'amount' => 1,
            'unit' => '次',
            'final'=> $truck_unloading,
            'note'=> '根据柜型确定',
        ];
    }
    public function getChargeDetails()
    {
        $charge_details = [];
        $charge_details[] = $this->getTruckUnloading();
        foreach ($this->outboundOrders as $outbound) {
            if ($outbound->currentState() == TruckOutboundOrder::STATE_PAUSED) {
                continue;
            }
            $details = $outbound->charge_details;
            if (empty($details)) {
                throw new LogicException("{$outbound->outbound_sn}:收费项目不能为空");
            }
            $charge_details = array_merge($charge_details, $details);
        }
        $this->charge_details = $charge_details;
        $this->save();
        return $this->charge_details;
    }
    public function formInvoice()
    {
        $invoices = [];
        $item = $this->getTruckUnloading();
        $invoices[] = [
            "name" => $item['name'],
            "plan_amount" => $item['final'],
            "charged_at" => Carbon::now(),
            "identifier_type" => (string)self::class,
            "identifier" => (string)$this->id,
            "mode" => UserPanelService::CHARGE_MODE_ONCE,
        ];
        foreach ($this->outboundOrders as $outbound) {
            if ($outbound->currentState() == TruckOutboundOrder::STATE_PAUSED) {
                continue;
            }
            $outbound_invoices = $outbound->formInvoice();
            $invoices = array_merge($invoices, $outbound_invoices);
        }
        return $invoices;
    }
    public function formChargeDetail()
    {
        $detail = '卡车库内操作单扣费,';
        $charge_details = $this->getChargeDetails();
        foreach ($charge_details as $item) {
            $detail .= $item['cn'];
            $detail .= ":";
            $detail .= $item['final'];
            $detail .= ",";
        }
        return rtrim($detail, ',');
    }

    public static function generateSN($user_id)
    {
        $today = date('ymd');
        $namespace = 'truck_inbound_order' . $user_id . $today;
        $id = str_pad(Incrementer::nextVal($namespace), 3, '0', STR_PAD_LEFT);

        return self::INBOUND_ORDER_PREFIX . $user_id . $today . $id;
    }

    public function getUser()
    {
        $user = User::find($this->user_id);
        if (!$user) {
            throw new LogicException("您没有数据访问权限操作这个客户");
        }
        return $user;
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
}
