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
    public const TYPE_TRUCK = 'truck';  // 卡车派送
    public const TYPE_SHIP = 'ship'; // 海柜直送
    public const TYPE_HOLD = 'hold'; // 暂存
    public const TYPE_OTHER = 'other'; // 其他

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
        'ready_time' => 'datetime',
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
        'remark',
        'charge_details',
        'user_id',
        'warehouse_id',
    ];
    public static $rules = [
        'inbound_id' => 'required|numeric|gt:0',
        'container_number' => 'required|string|max:31',
        'outbound_dest' => 'required|string|in:amazon,zipto,private',
        'outbound_type' => 'required|string|in:express,partly,full',
        'shipping_channel_key' => 'nullable|string|max:31',
        'shipping_mark' => 'nullable|string|max:31',
        'shipment_id' => 'nullable|string|max:31',
        'is_custom' => 'boolean',
        'amazon_ref' => 'nullable|string|max:31',
        'express_ref' => 'nullable|string|max:31',
        'zipto_ref' => 'nullable|string|max:17',
        'count' => 'required|numeric|between:0,32767',
        'volume' => 'required|numeric|between:0,32767',
        'actual_weight' => 'required|numeric|between:0,32767',
        'remark' => 'nullable|string|max:255',
        'charge_details' => 'nullable|array',
        'user_id' => 'required|numeric|gt:80000',
        'warehouse_id' => 'required|numeric|gt:0',
        'cargo_receipt' => 'nullable|string|max:255',
        'proof_of_delivery' => 'nullable|string|max:255',
        'pallet_count' => 'nullable|numeric|between:0,32767',
        'pallet_size' => 'nullable|string|max:255',
        'plan_fba_time' => 'nullable|date',
        'actual_fba_time' => 'nullable|date|after_or_equal:plan_fba_time',
        'pallet_time' => 'nullable|date',
        'ready_time' => 'nullable|date',
        'shipping_time' => 'nullable|date|after:ready_time',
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
                    if ($this->outbound_type == self::TYPE_TRUCK || $this->outbound_type == self::TYPE_SHIP) {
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
            $entry_order = null;
            $entry_state = '';
            if ($is_bulk) {
                $entry_order = BulkWarehouseEntry::where('entryId', $this->zipto_ref)->first();
                $entry_state = BulkWarehouseEntry::STATE_ON_SHELVES;
            } else {
                $entry_order = WarehouseEntry::where('entryId', $this->zipto_ref)->first();
                $entry_state = WarehouseEntry::STATE_ON_SHELVES;
            }
            if (empty($entry_order)) {
                throw new LogicException("{$this->outbound_sn}:WarehouseEntry order not found");
            }
            if ($entry_order->currentState() == $entry_state) {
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
        $vali = validator($data, [
            'country' => 'nullable|string|max:5',
            'state' => 'nullable|string|max:7',
            'city' => 'nullable|string|max:63',
            'street1' => 'required|string|max:255',
            'postal_code' => 'required|numeric|gt:0',
            'phone' => 'nullable|numeric|string',
            'email' => 'nullable|email|max:31',
        ]);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        $address = new OrderAddress([
            'country' => $data['country'],
            'state' => $data['state'],
            'city' => $data['city'],
            'postal_code' => $data['postal_code'],
            'street1' => $data['street1'],
            'street2' => $data['street2'],
            'phone' => $data['phone'],
            'email' => $data['email'],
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
        $user = User::find($this->user_id);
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
