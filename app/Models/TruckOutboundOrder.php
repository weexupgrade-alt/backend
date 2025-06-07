<?php

namespace App\Models;

use App\ChargeDetail;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Incrementer;
use App\OrderAddress;
use App\Services\Business\Charge\Manager\TruckOutboundOrderManager;
use App\Traits\ChargeTable;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\TruckOutboundOrder
 *
 * @property int $id
 * @property string $outbound_sn
 * @property int $inbound_id
 * @property string $state
 * @property string|null $outbound_type 快递/卡派/暂存/其他
 * @property string|null $outbound_dest 配送至 亚马逊/至美通/私人地址
 * @property string|null $container_number 柜号
 * @property string $shipping_mark 外箱唛
 * @property string|null $shipment_id
 * @property bool $is_custom 是否自提
 * @property string|null $warehouse_code 仓库代码
 * @property string|null $amazon_ref
 * @property string|null $tracking_number
 * @property string|null $zipto_ref
 * @property int $count 件数
 * @property string $volume 体积
 * @property string $actual_weight 实重
 * @property string|null $remark 备注
 * @property array|null $charge_table
 * @property int $user_id
 * @property int $warehouse_id
 * @property int|null $pallet_count 卡板数
 * @property string|null $pallet_size 卡板尺寸
 * @property array|null $cargo_receipt 签收凭证
 * @property array|null $proof_of_delivery 送达凭证
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $plan_fba_time 计划送FBA时间
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $actual_fba_time 实际送FBA时间
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $pallet_time 打托完成时间
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $ready_time 等待发货时间
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $shipping_time 发货时间
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $pickup_time 揽收时间
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $paused_time 暂扣时间
 * @property string|float $shipping_fee 运费
 * @property string|float $custom_fee 自提费
 * @property string|null $custom_contact 自提联系人
 * @property string|null $custom_mobile 自提联系电话
 * @property string|null $custom_pick_time 预约自提时间
 * @property int $actual_count 实到件数
 * @property array|null $bill_of_landing 取货凭证
 * @property string $currency 多币种参数
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $reject_remark 驳回备注
 * @property-read OrderAddress|null $address
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $charge_items
 * @property-read mixed $pallet_size_h
 * @property-read mixed $pallet_size_l
 * @property-read mixed $pallet_size_w
 * @property-read mixed $sub_total
 * @property-read \App\Models\TruckInboundOrder|null $inboundOrder
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read User $user
 */
class TruckOutboundOrder extends Model implements Auditable
{
    use ChargeTable;
    use StateMachine;
    use AuditableTrait;
    use HasSnowflakePrimary;
    use CurrencyStorage;
    use SoftDeletes;

    public const STATE_DRAFT = 'draft';
    public const STATE_WAITING_FOR_SORT = 'waiting_for_sort';
    public const STATE_SORTED = 'sorted';
    public const STATE_REQUEST_PAUSE = 'request_pause';
    public const STATE_PAUSED = 'paused';
    public const STATE_WAITING_FOR_SHIP = 'waiting_for_ship';
    public const STATE_WAITING_CONFIRM_CUSTOM_PICK = 'waiting_confirm_custom_pick';
    public const STATE_REJECTED_CUSTOM_PICK = 'rejected_custom_pick';
    public const STATE_CONFIRMED_CUSTOM_PICK = 'confirmed_custom_pick';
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

    public const STORAGE_FREE_DAYS = 7;

    protected $chargeManager;

    protected $appends = [
        'pallet_size_l',
        'pallet_size_w',
        'pallet_size_h',
        'sub_total',
        'charge_items'
    ];

    protected $casts = [
        'charge_table'      => 'array',
        'created_at'        => 'datetime',
        'updated_at'        => 'datetime',
        'plan_fba_time'     => 'datetime',   // 计划FBA时间
        'actual_fba_time'   => 'datetime',   // 实际FBA时间
        'pallet_time'       => 'datetime',   // 打托完成时间
        'shipping_time'     => 'datetime',   // 交付时间
        'pickup_time'       => 'datetime',   // 揽收时间
        'ready_time'        => 'datetime',   // 等待发货时间
        'paused_time'       => 'datetime',   // 暂存时间
        'cargo_receipt'     => 'array',
        'proof_of_delivery' => 'array',
        'bill_of_landing'   => 'array',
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
        'actual_count',
        'remark',
        'charge_table',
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
        'paused_time',
        'bill_of_landing',
        'custom_fee',
        'custom_pick_time',
        'custom_contact',
        'custom_mobile',
    ];
    public static $rules = [
        'inbound_id' => 'required|numeric|gt:0',
        'container_number' => 'nullable|string',
        'outbound_type' => 'required|string|in:express,truck,hold,other',
        'shipping_mark' => 'required|alpha_dash|between:1,30',
        'is_custom' => 'required|boolean',
        'shipment_id' => 'nullable|alpha_num|max:12',
        'amazon_ref' => 'nullable|alpha_num|max:8',
        'warehouse_code' => 'nullable|string|max:4',
        'tracking_number' => 'nullable|string|max:1024',
        'zipto_ref' => 'nullable|string|max:18',
        'count' => 'required|integer|between:1,10000',
        'volume' => 'required|numeric|between:0.01,10000',
        'actual_weight' => 'required|numeric|between:0.01,10000',
        'actual_count' => 'nullable|integer|gte:0',
        'shipping_fee' => 'nullable|numeric|gte:0',
        'custom_fee' => 'nullable|numeric|gte:0',
        'remark' => 'nullable|string|max:255',
        'charge_table' => 'nullable|array',
        'user_id' => 'required|numeric|gte:80000',
        'warehouse_id' => 'required|numeric|gt:0',
        'cargo_receipt' => 'nullable|array',
        'proof_of_delivery' => 'nullable|array',
        'pallet_count' => 'nullable|integer|between:1,10000',
        'pallet_size' => 'nullable|regex:/\d{1,3},\d{1,3},\d{1,3}/',
        'plan_fba_time' => 'nullable|date',
        'actual_fba_time' => 'nullable|date|after_or_equal:plan_fba_time',
        'pallet_time' => 'nullable|date',
        'ready_time' => 'nullable|date', // TODO: pallet_time 手动填写，read_time 系统填写当前时间，pallet_time 如果晚于当前时间会卡死流程
        'shipping_time' => 'nullable|date|after_or_equal:ready_time',
        'pickup_time' => 'nullable|date|after_or_equal:shipping_time',
        'paused_time' => 'nullable|date',
        'bill_of_landing' => 'nullable|array',
        'custom_pick_time' => 'nullable|date|after:now',
        'custom_contact' => 'nullable|string|max:30',
        'custom_mobile' => 'nullable|regex:/.*/|max:15',
    ];

    protected $changeTypeAvailableState = [
        self::STATE_PAUSED,
        self::STATE_WAITING_FOR_SORT,
        self::STATE_SORTED,
        self::STATE_WAITING_FOR_SHIP,
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [
            self::STATE_DRAFT,
            self::STATE_WAITING_FOR_SORT,
            self::STATE_SORTED,
            self::STATE_REQUEST_PAUSE,
            self::STATE_PAUSED,
            self::STATE_WAITING_FOR_SHIP,
            self::STATE_UNCHARGED,
            self::STATE_FINISHED,
        ];
        $events = [
            [
                'name' => 'submit' ,
                'from' => self::STATE_DRAFT,
                'to' => self::STATE_WAITING_FOR_SORT,
            ],
            [
                'name' => 'sort' ,
                'from' => self::STATE_WAITING_FOR_SORT,
                'to' => self::STATE_SORTED,
                'before' => function () {
                    $this->checkShippingTime();
                    $this->checkActualCount();
                }
            ],
            [
                'name' => 'request_pause' ,
                'from' => [self::STATE_WAITING_FOR_SORT,self::STATE_SORTED,self::STATE_WAITING_FOR_SHIP],
                'to' => self::STATE_REQUEST_PAUSE,
            ],
            [
                'name' => 'confirm_pause' ,
                'from' => [self::STATE_REQUEST_PAUSE,self::STATE_WAITING_FOR_SORT],
                'to' => self::STATE_PAUSED,
                'before' => function () {
                    $this->checkShippingTime();
                    $this->checkActualCount();
                },
                'after' => function () {
                    $this->paused_time = Carbon::now();
                    $this->save();
                    $this->inboundOrder->checkFinish();
                }
            ],
            [
                'name' => 'continue' ,
                'from' => self::STATE_PAUSED,
                'to' => self::STATE_SORTED,
                'before' => function () {
                    $this->checkOutboundTypeNotHold();
                },
            ],
            [
                'name' => 'ready' ,
                'from' => self::STATE_SORTED,
                'to' => self::STATE_WAITING_FOR_SHIP,
                'before' => function () {
                    $this->ready_time = Carbon::now();
                    $this->canRunReadyEvent();
                }
            ],
            [
                'name' => 'request_custom_pick' ,
                'from' => [self::STATE_WAITING_FOR_SHIP,self::STATE_REJECTED_CUSTOM_PICK],
                'to' => self::STATE_WAITING_CONFIRM_CUSTOM_PICK,
                'before' => function () {
                    $this->canRunRequestCustomPickEvent();
                }
            ],
            [
                'name' => 'reject_custom_pick' ,
                'from' => self::STATE_WAITING_CONFIRM_CUSTOM_PICK,
                'to' => self::STATE_REJECTED_CUSTOM_PICK,
            ],
            [
                'name' => 'confirm_custom_pick' ,
                'from' => self::STATE_WAITING_CONFIRM_CUSTOM_PICK,
                'to' => self::STATE_CONFIRMED_CUSTOM_PICK,
                'before' => function () {
                    $this->canRunConfirmCustomPickEvent();
                }
            ],
            [
                'name' => 'uncharge',
                'from' => [self::STATE_CONFIRMED_CUSTOM_PICK,self::STATE_WAITING_FOR_SHIP],
                'to' => self::STATE_UNCHARGED,
            ],
            [
                'name' => 'finish' ,
                'from' => [self::STATE_WAITING_FOR_SHIP,self::STATE_CONFIRMED_CUSTOM_PICK,self::STATE_UNCHARGED],
                'to' => self::STATE_FINISHED,
                'before' => function () {
                    $this->canRunFinishEvent();
                    if ($this->inboundOrder->isFinished()) {
                        $this->charge();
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
        static::creating(
            function ($model) {
                if (empty($model->inbound_id)) {
                    throw new LogicException(Helper::trans('truck-outbound-order.construct.inbound-id-required'));
                }
                $model->outbound_sn = self::generateSN($model->user_id);

                // 确定配送目的地
                if (!empty($model->amazon_ref) || !empty($model->shipment_id) || !empty($model->warehouse_code)) {
                    $model->outbound_dest = TruckOutboundOrder::DEST_AMAZON;
                } elseif (!empty($model->zipto_ref)) {
                    $model->outbound_dest = TruckOutboundOrder::DEST_ZIPTO;
                } else {
                    $model->outbound_dest = TruckOutboundOrder::DEST_PRIVATE;
                }
            }
        );
        self::currencyBoot();
    }

    public function checkValid()
    {
        $warehouse = Warehouse::find($this->warehouse_id);
        if (!$warehouse || $warehouse->has_truck_service === false) {
            throw new LogicException(Helper::trans('truck-outbound-order.check-valid.warehouse-unavailable'));
        }
        // 非至美通头程、非暂存需包含地址
        if ($this->requireAddress()) {
            if (!$this->address) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.address-required', ['outbound_sn' => $this->outbound_sn]));
            }
            if (empty($this->address->phone) && empty($this->address->email)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.phone-or-email-required', ['outbound_sn' => $this->outbound_sn]));
            }
        }
        if ($this->outbound_dest == self::DEST_ZIPTO) {
            // 校验至美通 大宗\小包 头程订单
            if (empty($this->zipto_ref)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.zipto-ref-missing', ['outbound_sn' => $this->outbound_sn]));
            }
            if (!InboundOrder::isValidEntryId($this->zipto_ref)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.zipto-ref-invalid', ['outbound_sn' => $this->outbound_sn]));
            }
            $isBulk = starts_with($this->zipto_ref, 'BA');
            $entryOrder = null;
            $entryState = '';
            if ($isBulk) {
                $entryOrder = InboundOrder::where('entryId', $this->zipto_ref)->first();
                $entryState = InboundOrder::STATE_ON_SHELVES;
            } else {
                $entryOrder = InboundOrder::where('entryId', $this->zipto_ref)->first();
                $entryState = InboundOrder::STATE_ON_SHELVES;
            }
            if (empty($entryOrder)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.zipto-ref-not-found', ['outbound_sn' => $this->outbound_sn]));
            }
            if ($entryOrder->currentState() == $entryState) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.zipto-ref-shelved', ['outbound_sn' => $this->outbound_sn]));
            }
        }
        if ($this->outbound_dest == self::DEST_AMAZON) {
            // 亚马逊关联检查
            if (empty($this->warehouse_code)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.warehouse-code-required', ['outbound_sn' => $this->outbound_sn]));
            }
            if (empty($this->shipment_id)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.shipment-id-required', ['outbound_sn' => $this->outbound_sn]));
            }
            if (empty($this->amazon_ref)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.ref-id-required', ['outbound_sn' => $this->outbound_sn]));
            }
            if (!preg_match("/^(FBA)[\w]{9}$/", $this->shipment_id)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.shipment-id-invalid', ['outbound_sn' => $this->outbound_sn]));
            }
        }
    }
    public function requireAddress()
    {
        return (empty($this->zipto_ref) && $this->outbound_type != self::TYPE_HOLD);
    }

    public function checkOutboundTypeNotHold()
    {
        if ($this->outbound_type == self::TYPE_HOLD) {
            throw new LogicException(Helper::trans('truck-outbound-order.check-valid.change-outbound-type'));
        }
    }

    public function sortEventOnType()
    {
        if ($this->outbound_type == self::TYPE_HOLD) {
            $this->runEvent('confirm_pause');
        } else {
            $this->runEvent('sort');
        }
    }

    public function storeAddress($data)
    {
        $vali = validator(
            $data,
            [
            'country' => 'required|string|max:2',
            'state' => 'required|string|max:2',
            'city' => 'required|string|max:30',
            'street1' => 'required|string|max:255',
            'street2' => 'nullable|string|max:255',
            'postal_code' => 'required|alpha_num|between:5,10',
            'phone' => 'nullable|regex:/.*/|max:15',
            'email' => 'nullable|email',
            ]
        );
        if ($vali->fails()) {
            throw new LogicException(Helper::trans("exceptions.common.message", ['message' => $vali->errors()->first()]));
        }
        if (empty($data['phone']) && empty($data['email'])) {
            throw new LogicException(Helper::trans('truck-outbound-order.store-address.phone-or-email-required'));
        }
        $address = new OrderAddress(
            [
            'country' => $data['country'],
            'state' => $data['state'],
            'city' => $data['city'],
            'postal_code' => $data['postal_code'],
            'street1' => $data['street1'],
            'street2' => $data['street2'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            ]
        );
        $address->orderable_type = self::class;
        $address->orderable_id = $this->id;
        $address->save();
    }

    public static function generateSN($userId)
    {
        $today = date('ymd');
        $namespace = 'truck_outbound_order' . $userId . $today;
        $padLength = Incrementer::padLength(3);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);

        return self::OUTBOUND_ORDER_PREFIX . $userId . $today . $id;
    }

    public function checkOutboundTypeChange()
    {
        if (!in_array($this->currentState(), $this->changeTypeAvailableState)) {
            throw new LogicException(Helper::trans('truck-outbound-order.check-valid.cannot-change-outbound-type'));
        }
        if ($this->isState(self::STATE_WAITING_FOR_SHIP)) {
            $this->changeState(self::STATE_SORTED);
        }
    }

    public function checkIsCustomChange()
    {
        if (!in_array($this->currentState(), $this->changeTypeAvailableState)) {
            throw new LogicException(Helper::trans('truck-outbound-order.check-valid.cannot-change-custom-type'));
        }
        $this->custom_fee = 0;
        $this->shipping_fee = 0;
        $this->save();
    }

    public function checkActualCount()
    {
        if ($this->actual_count <= 0) {
            // 实际数量可能超过预报数量，装错或填写错误
            throw new LogicException(Helper::trans('truck-outbound-order.check-valid.actual-count-error'));
        }
    }
    public function checkShippingTime()
    {
        if (!$this->inboundOrder->actual_shipping_time) {
            throw new LogicException(Helper::trans('truck-outbound-order.check-valid.actual-shipping-time-required'));
        }
    }
    public function canRunReadyEvent()
    {
        $this->checkValid();
        if ($this->outbound_type == self::TYPE_HOLD) {
            throw new LogicException(Helper::trans('truck-outbound-order.check-valid.select-outbound-type'));
        }
        if ($this->outbound_type == self::TYPE_TRUCK) {
            if (empty($this->pallet_time)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.pallet-time-required'));
            }
            if (empty($this->pallet_count)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.pallet-count-required'));
            }
            if (empty($this->pallet_size)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.pallet-size-required'));
            }
        }
    }
    public function canRunRequestCustomPickEvent()
    {
        if (!$this->is_custom) {
            throw new LogicException(Helper::trans('truck-outbound-order.check-valid.not-custom-order'));
        }
        if (empty($this->custom_pick_time)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.pickup-time-required'));
        }
        if ($this->outbound_type == self::TYPE_TRUCK) {
            if (empty($this->custom_contact)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.pickup-contact-required'));
            }
            if (empty($this->custom_mobile)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.pickup-phone-required'));
            }
        }
    }

    public function canRunConfirmCustomPickEvent()
    {
        if (!$this->is_custom) {
            throw new LogicException(Helper::trans('truck-outbound-order.can-run-confirm-custom-pick-event.not-custom-order'));
        }
        if ($this->outbound_type == self::TYPE_TRUCK) {
            if (empty($this->bill_of_landing)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.bol-required'));
            }
        }
    }

    public function canRunFinishEvent()
    {
        if ($this->is_custom) {
            if (!$this->isState(self::STATE_CONFIRMED_CUSTOM_PICK)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.custom-order-cannot-complete'));
            }
            if (round($this->custom_fee) <= 0) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.custom-fee-required'));
            }
        } else {
            if (!$this->isState(self::STATE_WAITING_FOR_SHIP)) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.non-custom-order-cannot-complete'));
            }
            if (round($this->shipping_fee) <= 0) {
                throw new LogicException(Helper::trans('truck-outbound-order.check-valid.shipping-fee-required'));
            }
        }
        if ($this->inboundOrder->isState(TruckInboundOrder::STATE_SUBMITTED)) {
            $this->inboundOrder->runEvent('process');
        }
        if ($this->outbound_type == self::TYPE_TRUCK) {
            if (
                ($this->outbound_dest == self::DEST_AMAZON || $this->outbound_dest == self::DEST_PRIVATE)
                && (empty($this->plan_fba_time) || empty($this->actual_fba_time))
            ) {
                throw new LogicException(Helper::trans('truck-outbound-order.can-run-finish-event.fba-time-required'));
            }
            $this->pickup_time = Carbon::now();
            if (empty($this->proof_of_delivery)) {
                throw new LogicException(Helper::trans('truck-outbound-order.can-run-finish-event.proof-of-delivery-required'));
            }
        } elseif ($this->outbound_type == self::TYPE_EXPRESS) {
            // 默认时间为提柜到仓第二天交付，遇到周末顺延至周一交付
            // 此处提柜到仓使用卸柜入库的时间，交付时间为系统中的发货时间
            $actualShippingTime = Carbon::parse($this->inboundOrder->actual_shipping_time);
            $this->shipping_time = $actualShippingTime->addDays(1);
            if (Carbon::parse($this->shipping_time)->isWeekend()) {
                $this->shipping_time = $actualShippingTime->next(Carbon::MONDAY);
            }
        }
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
    public function getShippingChargeName()
    {
        return TruckOutboundOrderManager::getChargeName('CHARGE_NAME_SHIPPING', 'name');
    }
    public function getStorageChargeName()
    {
        return TruckOutboundOrderManager::getChargeName('CHARGE_NAME_STORAGE', 'name');
    }
    public function getUnloadingChargeName()
    {
        return TruckOutboundOrderManager::getChargeName('CHARGE_NAME_UNLOADING', 'name');
    }

    public function getPickupSelfChargeName()
    {
        // 自提费
        return TruckOutboundOrderManager::getChargeName('CHARGE_NAME_PICKUP_SELF', 'name');
    }
    public function getSkipChargeArray()
    {
        return [
            $this->getShippingChargeName(),
            $this->getStorageChargeName(),
            $this->getPickupSelfChargeName(),
            $this->getUnloadingChargeName(),
        ];
    }
    public function getDefaultChargeItems()
    {
        return $this->inboundOrder->getDefaultChargeItems();
    }
    public function getChargeTable()
    {
        return $this->charge_table ?? [];
    }
    public function checkChargeTable()
    {
        $chargeTable = [];
        if ($this->is_custom) {
            $chargeTable[] = $this->getCustomFee();
        } else {
            $chargeTable[] = $this->getShippingFee();
        }
        if (!is_null($this->paused_time)) {
            $chargeTable[] = $this->getStorage();
        }
        $skip = $this->getSkipChargeArray();
        foreach ($this->getChargeTable() as $charge) {
            if (in_array($charge['name'], $skip)) {
                continue;
            }
            $merged = $this->checkAndMergeItem($charge);
            if (!is_null($merged)) {
                $chargeTable[] = $merged;
            }
        }
        $this->charge_table = $chargeTable;
        return $this;
    }

    public function getStorage()
    {
        if (!$this->inboundOrder->actual_shipping_time) {
            throw new LogicException(Helper::trans('truck-outbound-order.get-storage.actual-shipping-time-required'));
        }
        $startTime = Carbon::parse($this->inboundOrder->actual_shipping_time);
        if (Carbon::now()->isBefore($startTime)) {
            throw new LogicException(Helper::trans('truck-outbound-order.get-storage.actual-shipping-time-invalid'));
        }
        $diffDays = Carbon::now()->diffInDays($startTime);
        $calculatedDays = max($diffDays - self::STORAGE_FREE_DAYS, 0);
        $storageCharge = $this->getStorageOriginCharge();
        $storageFee = bcmul((string)$calculatedDays, (string)$storageCharge, 2);
        $storageAmount = $this->getStorageAmount();
        $finalPrice = bcmul((string)$storageAmount, (string)$storageFee, 2);

        $item = $this->getChargeItem($this->getStorageChargeName());
        $item['price'] = $storageFee;
        $item['amount'] = $storageAmount;
        $item['final_price'] = $finalPrice;
        $item['note'] = "暂存{$diffDays}天,前" . self::STORAGE_FREE_DAYS . "天免费";
        return $item;
    }

    public function getShippingFee()
    {
        $shipping = round($this->shipping_fee, 2);
        if ($shipping < 0) {
            throw new LogicException(Helper::trans('truck-outbound-order.get-shipping-fee.invalid'));
        }
        $item = $this->getChargeItem($this->getShippingChargeName());
        $item['amount'] = 1;
        $item['price'] = $shipping;
        $item['final_price'] = $shipping;
        return $item;
    }
    public function getCustomFee()
    {
        $customFee = round($this->custom_fee, 2);
        if ($customFee < 0) {
            throw new LogicException(Helper::trans('truck-outbound-order.get-custom-fee.invalid'));
        }
        $item = $this->getChargeItem($this->getPickupSelfChargeName());
        $item['amount'] = 1;
        $item['price'] = $customFee;
        $item['final_price'] = $customFee;
        return $item;
    }
    public function getStorageOriginCharge()
    {
        $charges = $this->getDefaultChargeItems();
        foreach ($charges as $item) {
            if ($item['name'] == $this->getStorageChargeName()) {
                return round($item['price'], 2);
            }
        }
        throw new LogicException(Helper::trans('truck-outbound-order.get-storage-origin-charge.failed'));
    }
    public function getStorageAmount()
    {
        $item = $this->getChargeItem($this->getStorageChargeName());
        $amount = intval($item['amount']);
        return $amount > 0 ? $amount : intval($this->count);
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
    public function getSubTotalAttribute()
    {
        return $this->getPrice();
    }
    public function getChargeItemsAttribute()
    {
        $result = [];
        foreach ($this->getDefaultChargeItems() as $item) {
            if ($item['name'] == $this->getUnloadingChargeName()) {
                continue;
            }
            if (is_null($this->paused_time) && $item['name'] == $this->getStorageChargeName()) {
                continue;
            }
            $result[] = $item;
        }
        return $result;
    }
    public function getOrderId()
    {
        return (string)$this->outbound_sn;
    }
    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new TruckOutboundOrderManager($this);
        }
        return $this->chargeManager;
    }
    public function charge()
    {
        try {
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $this->inboundOrder->warehouse_id]);
            $chargeManager->doCharge();
        } catch (Exception $e) {
            Helper::writeLog('truck-service-error', $e->getMessage());
            throw $e;
        } finally {
            if (
                $this->isState(self::STATE_WAITING_FOR_SHIP)
                || $this->isState(self::STATE_CONFIRMED_CUSTOM_PICK)
            ) {
                $this->runEvent('uncharge');
            }
        }
    }
}
