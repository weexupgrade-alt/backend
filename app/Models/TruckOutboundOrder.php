<?php

namespace App\Models;

use App\User;
use Carbon\Carbon;
use App\Incrementer;
use App\OrderAddress;
use App\WarehouseEntry;
use App\BulkWarehouseEntry;
use App\Traits\StateMachine;
use App\Models\TruckInboundOrder;
use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\UserPanel\UserPanelService;
use OwenIt\Auditing\Auditable as AuditableTrait;

class TruckOutboundOrder extends Model implements Auditable
{
    use AuditableTrait;
    use StateMachine;
    use HasSnowflakePrimary;

    public const STATE_DRAFT = 'draft';
    public const STATE_WAITING = 'waiting';
    public const STATE_SORTED = 'sorted';
    public const STATE_REQUEST_PAUSE = 'request_pause';
    public const STATE_PAUSED = 'paused';
    public const STATE_WAITING_FOR_SHIP = 'waiting_for_ship';
    public const STATE_FINISHED = 'finished';
    public const STATE_UNCHARGED = 'uncharged';

    public const TYPE_EXPRESS = 'express';  // 快递
    public const TYPE_PARTLY = 'partly';  // 散卡、散柜
    public const TYPE_FULL = 'full'; // 整柜

    public const DEST_AMAZON = 'amazon'; // 配送至亚马逊
    public const DEST_ZIPTO = 'zipto'; // 至美通头程
    public const DEST_PRIVATE = 'private'; // 配送至私人地址

    public const OUTBOUND_ORDER_PREFIX = 'TO';

    protected $casts = [
        'charge_details' => 'array',
        'plan_fba_time' => 'datetime',
        'actual_fba_time' => 'datetime',
        'pallet_time' => 'datetime',
        'shipping_time' => 'datetime',
        'pickup_time' => 'datetime',
    ];
    protected $fillable = [
        'inbound_id',
        'container_number',
        'outbound_type',
        'outbound_dest',
        'shipping_channel_key',
        'shipping_mark',
        'shipment_id',
        'is_custom',
        'amazon_ref',
        'express_ref',
        'zipto_ref',
        'count',
        'volume',
        'actual_weight',
        'charge_details',
        'user_id',
        'cargo_receipt',
        'proof_of_delivery',
        'pallet_count',
        'pallet_size',
        'plan_fba_time',
        'actual_fba_time',
        'pallet_time',
        'ready_time',
        'shipping_time',
        'pickup_time',
    ];
    public static $rules = [
        'inbound_id' => 'required|numeric',
        'container_number' => 'required|string',
        'outbound_dest' => 'required|string',
        'outbound_type' => 'required|string',
        'shipping_channel_key' => 'nullable|string',
        'shipping_mark' => 'nullable|string',
        'shipment_id' => 'nullable|string',
        'shipment_address' => 'nullable|string',
        'is_custom' => 'boolean',
        'amazon_ref' => 'nullable|string',
        'express_ref' => 'nullable|string',
        'zipto_ref' => 'nullable|string',
        'count' => 'required|numeric|gt:0',
        'volume' => 'required|numeric|gt:0',
        'actual_weight' => 'required|numeric|gt:0',
        'charge_details' => 'nullable|array',
        'user_id' => 'required|numeric',
        'cargo_receipt' => 'nullable|string',
        'proof_of_delivery' => 'nullable|string',
        'pallet_count' => 'nullable|numeric|gt:0',
        'pallet_size' => 'nullable|string',
        'plan_fba_time' => 'nullable|date',
        'actual_fba_time' => 'nullable|date',
        'pallet_time' => 'nullable|date',
        'ready_time' => 'nullable|date',
        'shipping_time' => 'nullable|date',
        'pickup_time' => 'nullable|date',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [
            self::STATE_DRAFT,
            self::STATE_WAITING,
            self::STATE_SORTED,
            self::STATE_REQUEST_PAUSE,
            self::STATE_PAUSED,
            self::STATE_WAITING_FOR_SHIP,
            self::STATE_UNCHARGED,
            self::STATE_FINISHED,
        ];
        $events = [
            [
                'name'=>'submit' ,
                'from' => self::STATE_DRAFT,
                'to' => self::STATE_WAITING,
            ],
            [
                'name'=>'sort' ,
                'from' => self::STATE_WAITING,
                'to' => self::STATE_SORTED,
            ],
            [
                'name'=>'request_pause' ,
                'from' => [self::STATE_WAITING,self::STATE_SORTED],
                'to' => self::STATE_REQUEST_PAUSE,
            ],
            [
                'name'=>'confirm_pause' ,
                'from' => self::STATE_REQUEST_PAUSE,
                'to' => self::STATE_PAUSED,
            ],
            [
                'name'=>'continue' ,
                'from' => self::STATE_PAUSED,
                'to' => self::STATE_WAITING,
            ],
            [
                'name'=>'ready' ,
                'from' => self::STATE_SORTED,
                'to' => self::STATE_WAITING_FOR_SHIP,
                'before' => function () {
                    $this->ready_time = Carbon::now();
                    if (!$this->outbound_type == self::TYPE_EXPRESS) {
                        $this->pallet_time = Carbon::now();
                        if (empty($this->pallet_count)) {
                            throw new LogicException("pallet count required");
                        }
                        if (empty($this->pallet_size)) {
                            throw new LogicException("pallet size required");
                        }
                    }
                }
            ],
            [
                'name' => 'uncharge',
                'from'=> self::STATE_WAITING_FOR_SHIP,
                'to' => self::STATE_UNCHARGED,
            ],
            [
                'name' => 'finish' ,
                'from' => [self::STATE_WAITING_FOR_SHIP,self::STATE_UNCHARGED],
                'to' => self::STATE_FINISHED,
                'before' => function () {
                    if ($this->inboundOrder->currentState() == TruckInboundOrder::STATE_SUBMITTED) {
                        $this->inboundOrder->runEvent('process');
                    }
                    $this->shipping_time = Carbon::now();
                    if ($this->outbound_dest == self::DEST_ZIPTO) {
                        if (empty($this->shipping_time)) {
                            $this->shipping_time = Carbon::now();
                        }
                        if (empty($this->pickup_time)) {
                            $this->pickup_time = Carbon::now();
                        }
                    }
                    if ($this->outbound_dest == self::DEST_AMAZON) {
                        if (empty($this->plan_fba_time) || empty($this->actual_fba_time)) {
                            throw new LogicException("plan fba time and actual fba time required");
                        }
                    }
                    if ($this->is_custom) {
                        if (empty($this->cargo_receipt)) {
                            throw new LogicException("cargo receipt required");
                        }
                    } else {
                        if (empty($this->proof_of_delivery)) {
                            throw new LogicException("pod required");
                        }
                        if (empty($this->pickup_time)) {
                            $this->pickup_time = Carbon::now();
                        }
                    }
                    try {
                        // $this->getUser()->deduceBalance(
                        //     0,
                        //     UserPanelService::CHARGE_MODE_MSB,
                        //     $this->formInvoice(UserPanelService::CHARGE_MODE_MSB),
                        //     $this->getPrice(),
                        //     $this->formChargeDetail(),
                        //     (string)$this->outbound_sn,
                        //     (string)$this->id,
                        //     $this->charge_details
                        // );
                    } catch (LogicException $e) {
                        throw $e;
                    } finally {
                        if ($this->currentState() == self::STATE_WAITING_FOR_SHIP) {
                            $this->runEvent('uncharge');
                        }
                    }
                },
                'after' => function () {
                    if ($this->currentState() == self::STATE_FINISHED) {
                        $this->inboundOrder->checkFinish();
                    }
                }
            ],
        ];

        $this->createMachine($states, self::STATE_DRAFT, $events);
    }
    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->inbound_id)) {
                throw new LogicException("Inbound_id is required");
            }
            $model->outbound_sn = self::generateSN($model->user_id);
        });
    }

    public function checkValid()
    {
        if ($this->outbound_dest == self::DEST_ZIPTO) {
            // 校验至美通 大宗\小包 头程订单
            if (empty($this->zipto_ref)) {
                throw new LogicException("{$this->outbound_sn}:zipto ref is required");
            }
            if (!preg_match("/^(BA|O)8\d{14}$/", $this->zipto_ref)) {
                throw new LogicException("{$this->outbound_sn}:zipto ref is not valid");
            }
            $is_bulk = starts_with($this->zipto_ref, 'BA');
            $entry_class = $is_bulk ? WarehouseEntry::class : BulkWarehouseEntry::class;
            $entry_order = $entry_class::where('entryId', $this->zipto_ref)->first();
            if (empty($entry_order)) {
                throw new LogicException("{$this->outbound_sn}:WarehouseEntry order not found");
            }
            if ($entry_order->currentState() == $entry_class::STATE_ON_SHELVES) {
                throw new LogicException("{$this->outbound_sn}:Entry order state is already on shelves");
            }
            if (empty($this->warehouse_code)) {
                $this->warehouse_code = $entry_order->warehouse->code;
                $this->save();
            }
        } else {
            // 非至美通头程需包含地址
            if (!$this->address) {
                throw new LogicException("{$this->outbound_sn}:address is required");
            }
            if ($this->outbound_dest == self::DEST_AMAZON && empty($this->amazon_ref)) {
                // 亚马逊关联订单需要有相关 reference_id
                throw new LogicException("{$this->outbound_sn}:amazon ref is required");
            }
            if ($this->outbound_type == self::TYPE_EXPRESS && empty($this->express_ref)) {
                // 快递单需要有 tracking_no
                throw new LogicException("{$this->outbound_sn}:express ref is required");
            }
        }
    }

    public function storeAddress($data)
    {
        if (empty($data['street1'])) {
            throw new LogicException("Order address street required");
        }
        if (empty($data['postal_code'])) {
            throw new LogicException("Order address postal code required");
        }
        $address = new OrderAddress([
            'country' => $data['country'],
            'state' => $data['state'],
            'city' => $data['city'],
            'postal_code' => $data['postal_code'],
            'street1' => $data['street1'],
            'street2' => $data['street2'],
        ]);
        $address->orderable_type = self::class;
        $address->orderable_id = $this->id;
        $address->save();
    }

    public static function generateSN($user_id)
    {
        $today = date('ymd');
        $namespace = 'truck_outbound_order' . $user_id . $today;
        $id = str_pad(Incrementer::nextVal($namespace), 3, '0', STR_PAD_LEFT);

        return self::OUTBOUND_ORDER_PREFIX . $user_id . $today . $id;
    }

    public function getUser()
    {
        $user = User::find($this->userId);
        if (!$user) {
            throw new LogicException("You don't have the required privilege to access this user");
        }
        return $user;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
    public function inboundOrder()
    {
        return $this->belongsTo(TruckInboundOrder::class, 'inbound_id');
    }
    public function address()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }
}
