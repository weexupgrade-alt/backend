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

    public const STORAGE_FREE_DAYS = 7;

    protected $appends = [
        'pallet_size_l',
        'pallet_size_w',
        'pallet_size_h',
        'sub_total',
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
        'paused_time' => 'datetime',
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
        'paused_time',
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
        'zipto_ref' => 'nullable|string|max:17',
        'count' => 'required|integer|between:1,10000',
        'volume' => 'required|numeric|between:0.01,10000',
        'actual_weight' => 'required|numeric|between:0.01,10000',
        'drayage' => 'nullable|numeric',
        'remark' => 'nullable|string|max:255',
        'charge_details' => 'nullable|array',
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
                'before' => function () {
                    if (!$this->inboundOrder->actual_shipping_time) {
                        throw new LogicException("实际入库时间尚未填写");
                    }
                    if ($this->inboundOrder->truck_unloading <= 0) {
                        throw new LogicException("卸柜费尚未填写");
                    }
                }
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
                'before' => function () {
                    if (!$this->inboundOrder->actual_shipping_time) {
                        throw new LogicException("实际入库时间尚未填写");
                    }
                },
                'after' => function () {
                    $this->paused_time = Carbon::now();
                    $this->save();
                    $this->inboundOrder->checkFinish();
                }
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
                            throw new LogicException("请上传货物收据");
                        }
                    } elseif ($this->outbound_type == self::TYPE_EXPRESS) {
                        $this->shipping_time = Carbon::now();
                    }
                    if ($this->inboundOrder->isFinished()) {
                        try {
                            $this->getUser()->deduceBalance(
                                $this->inboundOrder->warehouse_id,
                                UserPanelService::CHARGE_MODE_ONCE,
                                $this->formInvoice(),
                                $this->getSubTotal(),
                                $this->formChargeDetail(),
                                (string)$this->outbound_sn,
                                (string)$this->id,
                                $this->charge_details
                            );
                        } catch (LogicException $e) {
                            throw $e;
                        } finally {
                            if ($this->currentState() == self::STATE_WAITING_FOR_SHIP) {
                                $this->runEvent('uncharge');
                            }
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
                throw new LogicException("库内操作单ID必填");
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
            throw new LogicException("选定的仓库不可用或没有卡车服务");
        }
        if ($this->outbound_dest == self::DEST_ZIPTO) {
            // 校验至美通 大宗\小包 头程订单
            if (empty($this->zipto_ref)) {
                throw new LogicException("{$this->outbound_sn}:至美通头程单号缺失");
            }
            if (!preg_match("/^(BA|A)8\d{14}$/", $this->zipto_ref)) {
                throw new LogicException("{$this->outbound_sn}:至美通头程单号填写不正确");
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
                throw new LogicException("{$this->outbound_sn}:至美通头程单未找到");
            }
            if ($entry_order->currentState() == $entry_state) {
                throw new LogicException("{$this->outbound_sn}:至美通头程单已上架");
            }
        } else {
            // 非至美通头程需包含地址
            if (!$this->address) {
                throw new LogicException("{$this->outbound_sn}:地址详情必填");
            }
            if (empty($this->address->phone) && empty($this->address->email)) {
                throw new LogicException("{$this->outbound_sn}:电话或邮件至少填写一个");
            }
            if ($this->outbound_dest == self::DEST_AMAZON) {
                // 亚马逊关联检查
                if (empty($this->warehouse_code)) {
                    throw new LogicException("{$this->outbound_sn}:仓库编码必填");
                }
                if (empty($this->shipment_id)) {
                    throw new LogicException("{$this->outbound_sn}:SHIPMENT ID必填");
                }
                if (empty($this->amazon_ref)) {
                    throw new LogicException("{$this->outbound_sn}: REF ID 必填");
                }
                if (!preg_match("/^(FBA)[\w]{9}$/", $this->shipment_id)) {
                    throw new LogicException("{$this->outbound_sn}:shipment_id格式不正确");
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
        if (empty($data['phone']) && empty($data['email'])) {
            throw new LogicException("电话和邮件地址必须填写一个");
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
            throw new LogicException("您没有数据访问权限操作这个客户");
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

    public function formInvoice()
    {
        $invoices = [];
        foreach ($this->charge_details as $item) {
            if ($item['final'] <= 0) {
                continue; // 仓储费可能为 0，用户面板 invoice 不允许传 0 值
            }
            $invoices[] = [
                "name" => $item['name'],
                "plan_amount" => $item['final'],
                "charged_at" => Carbon::now(),
                "identifier_type" => (string)self::class,
                "identifier" => (string)$this->id,
                "mode" => UserPanelService::CHARGE_MODE_ONCE,
            ];
        }
        return $invoices;
    }
    public function formChargeDetail()
    {
        $detail = '卡车操作条目扣费,';
        foreach ($this->charge_details as $item) {
            $detail .= $item['cn'];
            $detail .= ":";
            $detail .= $item['final'];
            $detail .= ",";
        }
        return rtrim($detail, ',');
    }

    public function checkChargeDetails()
    {
        $charge_details = [];
        $charge_details[] = $this->getDrayage();
        if (!is_null($this->paused_time)) {
            $charge_details[] = $this->getStorage();
        }
        if (!is_null($this->charge_details) && count($this->charge_details) > 0) {
            $items = $this->getChargeItems();
            $names = array_column($items, 'name');
            $skip = ['TRUCK_DRAYAGE','TRUCK_STORAGE'];
            foreach ($this->charge_details as $charge) {
                if (in_array($charge['name'], $skip)) {
                    continue;
                }
                $search = array_search($charge['name'], $names);
                if (!$search) {
                    throw new LogicException("未找到费用项目: {$charge['name']}");
                }
                $tmp = $items[$search];
                $round_final = round($charge['final']);
                if ($round_final < 0) {
                    throw new LogicException("扣费项目: {$tmp['cn']}计费错误");
                }
                $int_amount = intval($charge['amount']);
                if (bcmul((string)$int_amount, (string)$tmp['price'], 2) != $round_final) {
                    throw new LogicException("扣费项目: {$tmp['cn']}计费错误");
                }
                $charge_details[] = [
                    'name' => $tmp['name'],
                    'cn' => $tmp['cn'],
                    'unit' => $tmp['unit'],
                    'price' => $tmp['price'],
                    'amount' => $int_amount,
                    'final' => $round_final,
                    'note' => $tmp['note'],
                ];
            }
        }
        $this->charge_details = $charge_details;
        return $this;
    }

    public function getStorage()
    {
        if (!$this->inboundOrder->actual_shipping_time) {
            throw new LogicException("实际入库时间尚未填写");
        }
        $start_time = Carbon::parse($this->inboundOrder->actual_shipping_time);
        $diff_days = Carbon::now()->diffInDays($start_time);
        if ($diff_days < 0) {
            throw new LogicException("实际入库时间填写错误");
        }
        $calculated_diff_days = max($diff_days - self::STORAGE_FREE_DAYS, 0);
        $storage_charge = $this->getStorageCharge();
        $storage_fee = bcmul((string)$calculated_diff_days, (string)$storage_charge, 2);
        $storage_amount = $this->getStorageAmount();
        $final_fee = bcmul((string)$storage_amount, (string)$storage_fee, 2);
        return [
            'name' => 'TRUCK_STORAGE',
            'cn' => '仓储费',
            'price' => $storage_fee,
            'amount' => $storage_amount,
            'unit' => '卡板',
            'final'=> $final_fee,
            'note'=> "暂存{$diff_days}天,前".self::STORAGE_FREE_DAYS."天免费",
        ];
    }

    public function getDrayage()
    {
        if (empty($this->drayage)) {
            throw new LogicException("运费不能为空");
        }
        $drayage = round($this->drayage, 2);
        return [
            'name' => 'TRUCK_DRAYAGE',
            'cn' => '运费',
            'price' => $drayage,
            'amount' => 1,
            'unit' => '次',
            'final'=> $drayage,
            'note'=> '',
        ];
    }

    public function getSubTotal()
    {
        $charge_details = $this->charge_details ?? [];
        $sum = '0';
        foreach ($charge_details as $charge) {
            if (isset($charge['final'])) {
                $sum = bcadd((string)$charge['final'], $sum, 2);
            }
        }
        return round($sum, 2);
    }

    public function getStorageCharge()
    {
        $charges = $this->getChargeItems();
        foreach ($charges as $item) {
            if ($item['name'] == 'TRUCK_STORAGE') {
                return round($item['price'], 2);
            }
        }
        throw new LogicException("获取仓储费价格错误");
    }
    public function getStorageAmount()
    {
        $amount = intval($this->count);
        $charges = $this->charge_details ?? [];
        foreach ($charges as $item) {
            if ($item['name'] == 'TRUCK_STORAGE') {
                $amount = intval($item['amount']);
            }
        }
        return $amount;
    }

    public function getChargeItems()
    {
        return config('truck_outbound_charge');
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
        return $this->getSubTotal();
    }
}
