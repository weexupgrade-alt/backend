<?php

namespace App\Models;

use App\User;
use App\Warehouse;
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
    public const TYPE_HOLD = 'hold'; // 暂存
    public const TYPE_OTHER = 'other'; // 其他

    public const DEST_AMAZON = 'amazon'; // 配送至亚马逊
    public const DEST_ZIPTO = 'zipto'; // 至美通头程
    public const DEST_PRIVATE = 'private'; // 配送至私人地址

    public const OUTBOUND_ORDER_PREFIX = 'TO';

    protected $appends = [
        'pallet_size_l',
        'pallet_size_w',
        'pallet_size_h',
    ];

    protected $casts = [
        'charge_details' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'plan_fba_time' => 'datetime',
        'actual_fba_time' => 'datetime',
        'pallet_time' => 'datetime',
        'shipping_time' => 'datetime',
        'pickup_time' => 'datetime',
        'ready_time' => 'datetime',
        'cargo_receipt' => 'array',
        'proof_of_delivery' => 'array',
    ];
    protected $fillable = [
        'inbound_id',
        'container_number',
        'outbound_type',
        'shipping_mark',
        'shipment_id',
        'is_custom',
        'amazon_ref',
        'warehouse_code',
        'tracking_number',
        'zipto_ref',
        'count',
        'volume',
        'actual_weight',
        'remark',
        'charge_details',
        'user_id',
        'warehouse_id',
        'cargo_receipt',
        'proof_of_delivery',
        'pallet_time',
        'pallet_count',
        'pallet_size',
        'plan_fba_time',
        'actual_fba_time',
        'shipping_time',
        'pickup_time',
    ];
    public static $rules = [
        'inbound_id' => 'required|numeric|gt:0',
        'container_number' => 'required|string',
        'outbound_type' => 'required|string|in:express,truck,hold,other',
        'shipping_mark' => 'nullable|alpha_dash|between:1,30',
        'is_custom' => 'boolean',
        'shipment_id' => 'nullable|alpha_num|max:12',
        'amazon_ref' => 'nullable|alpha_num|max:8',
        'warehouse_code' => 'nullable|string|max:4',
        'tracking_number' => 'nullable|string|max:1024',
        'zipto_ref' => 'nullable|string|max:17',
        'count' => 'required|integer|between:0,10000',
        'volume' => 'required|numeric|between:0,10000',
        'actual_weight' => 'required|numeric|between:0,10000',
        'remark' => 'nullable|string|max:255',
        'charge_details' => 'nullable|array',
        'user_id' => 'required|numeric|gte:80000',
        'warehouse_id' => 'required|numeric|gt:0',
        'cargo_receipt' => 'nullable|array',
        'proof_of_delivery' => 'nullable|array',
        'pallet_count' => 'nullable|integer|between:0,10000',
        'pallet_size' => 'nullable|regex:/\d{1,3},\d{1,3},\d{1,3}/',
        'plan_fba_time' => 'nullable|date',
        'actual_fba_time' => 'nullable|date|after_or_equal:plan_fba_time',
        'pallet_time' => 'nullable|date|before_or_equal:now',
        'ready_time' => 'nullable|date|after_or_equal:pallet_time',
        'shipping_time' => 'nullable|date|after_or_equal:ready_time',
        'pickup_time' => 'nullable|date|after_or_equal:shipping_time',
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
                    if ($this->outbound_type == self::TYPE_TRUCK) {
                        if (empty($this->pallet_time)) {
                            throw new LogicException("请填写打托时间");
                        }
                        if (empty($this->pallet_count)) {
                            throw new LogicException("请填写卡板数");
                        }
                        if (empty($this->pallet_size)) {
                            throw new LogicException("请填写卡板尺寸");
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
                    if ($this->outbound_dest == self::DEST_AMAZON) {
                        if (empty($this->plan_fba_time) || empty($this->actual_fba_time)) {
                            throw new LogicException("请填写FBA时间");
                        }
                    }
                    if ($this->outbound_type == self::TYPE_TRUCK) {
                        $this->pickup_time = Carbon::now();
                        if (empty($this->proof_of_delivery)) {
                            throw new LogicException("请上传交货证明");
                        }
                    } elseif ($this->outbound_type == self::TYPE_EXPRESS) {
                        $this->shipping_time = Carbon::now();
                        if (empty($this->cargo_receipt)) {
                            throw new LogicException("请上传货物收据");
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

            // 确定配送目的地
            if (!empty($model->amazon_ref)|| !empty($model->shipment_id) || !empty($model->warehouse_code)) {
                $model->outbound_dest = TruckOutboundOrder::DEST_AMAZON;
            } elseif (!empty($model->zipto_ref)) {
                $model->outbound_dest = TruckOutboundOrder::DEST_ZIPTO;
            } else {
                $model->outbound_dest = TruckOutboundOrder::DEST_PRIVATE;
            }
        });
    }

    public function checkValid()
    {
        $warehouse = Warehouse::find($this->warehouse_id);
        if (!$warehouse || $warehouse->has_truck_service === false) {
            throw new LogicException("Selected warehouse is not available");
        }
        if ($this->outbound_dest == self::DEST_ZIPTO) {
            // 校验至美通 大宗\小包 头程订单
            if (empty($this->zipto_ref)) {
                throw new LogicException("{$this->outbound_sn}:zipto ref is required");
            }
            if (!preg_match("/^(BA|A)8\d{14}$/", $this->zipto_ref)) {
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
        } else {
            // 非至美通头程需包含地址
            if (!$this->address) {
                throw new LogicException("{$this->outbound_sn}:address is required");
            }
            if (empty($this->address->phone) && empty($this->address->email)) {
                throw new LogicException("{$this->outbound_sn}:either phone or email is required");
            }
            if ($this->outbound_dest == self::DEST_AMAZON) {
                // 亚马逊关联检查
                if (empty($this->warehouse_code)) {
                    throw new LogicException("{$this->outbound_sn}:warehouse code is required");
                }
                if (empty($this->shipment_id)) {
                    throw new LogicException("{$this->outbound_sn}:SHIPMENT ID code is required");
                }
                if (empty($this->amazon_ref)) {
                    throw new LogicException("{$this->outbound_sn}: REF ID is required");
                }
                if (!preg_match("/^(FBA)[\w]{9}$/", $this->shipment_id)) {
                    throw new LogicException("{$this->outbound_sn}:shipment_id is invalid");
                }
            }
        }
    }

    public function storeAddress($data)
    {
        $vali = validator($data, [
            'country' => 'required|string|max:2',
            'state' => 'required|string|max:2',
            'city' => 'required|string|max:30',
            'street1' => 'required|string|max:255',
            'street2' => 'nullable|string|max:255',
            'postal_code' => 'required|alpha_num|between:5,10',
            'phone' => 'nullable|regex:/.*/|max:15',
            'email' => 'nullable|email',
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
            'street2' => $data['street2'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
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

    public function getPalletSizeLAttribute()
    {
        if (empty($this->pallet_size)) {
            return 48;
        }
        return intval(explode(',', $this->pallet_size)[0]);
    }
    public function getPalletSizeWAttribute()
    {
        if (empty($this->pallet_size)) {
            return 40;
        }
        return intval(explode(',', $this->pallet_size)[1]);
    }
    public function getPalletSizeHAttribute()
    {
        if (empty($this->pallet_size)) {
            return 0;
        }
        return intval(explode(',', $this->pallet_size)[2]);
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
        return $this->morphOne(OrderAddress::class, 'orderable')->select('country', 'state', 'city', 'street1', 'street2', 'postal_code', 'phone', 'email');
    }
}
