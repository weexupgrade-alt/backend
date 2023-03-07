<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;
use App\Traits\StateMachine;
use App\Traits\HasSnowflakePrimary;
use App\Incrementer;
use App\AdminUser;
use App\User;
use App\Models\ExternalShortLink;
use App\Exceptions\LogicException;
use App\MessageHelper;
use App\Services\Sender\SenderService;
use App\Services\UserPanel\UserPanelService;
use Carbon\Carbon;

class TruckDeliveryOrder extends Model implements Auditable
{
    use AuditableTrait;
    use StateMachine;
    use HasSnowflakePrimary;

    public const STATE_DRAFT = 'draft';
    public const STATE_SUBMITTED = 'submitted';
    public const STATE_APPOINTED = 'appointed';
    public const STATE_LOADED = 'loaded';
    public const STATE_DELIVERED = 'delivered';
    public const STATE_UNLOADED = 'unloaded';
    public const STATE_RETURNED = 'returned';
    public const STATE_FINISHED = 'finished';
    public const STATE_UNCHARGED = 'uncharged';

    public const DELIVERY_ORDER_PREFIX = 'TD';

    protected $hidden = ['deliveryFiles'];

    protected $appends = ['emails','subtotal'];

    protected $casts = [
        'deliveryFiles' => 'array',
        'chargeTable' => 'array',
        'arrivedAt' => 'datetime',
        'shipUnloadAt' => 'datetime',
        'freeChargeUntil' => 'datetime',
        'appointed_at' => 'datetime',
        'loaded_at' => 'datetime',
        'delivered_at' => 'datetime',
        'unloaded_at' => 'datetime',
        'returned_at' => 'datetime',
        'history_change' => 'array',
        'extra_files' => 'array',
    ];

    protected $fillable = [
        'queryId',
        'adminId',
        'email',
        'chargeTable',
        'arrivedAt',
        'shipUnloadAt',
        'freeChargeUntil',
        'freePerDiemUntil',
        'containerNumber',
        'punumber',
        'pod',
        'eir',
        'appointed_at',
        'loaded_at',
        'delivered_at',
        'unloaded_at',
        'returned_at',
        'history_change',
        'extra_files',
    ];

    protected $saveHistory = [
        'email',
        'containerNumber',
        'arrivedAt',
        'freeChargeUntil',
        'freePerDiemUntil',
        'shipUnloadAt',
    ];

    public static $rules = [
        'queryId' => 'required|numeric|gt:0',
        'adminId' => 'nullable|numeric|gt:0',
        'userId' => 'numeric|gte:80000',
        'email' => 'required|string|max:255',
        'dourl' => 'nullable|string|max:255',
        'deliveryFiles' => 'array',
        'chargeTable' => 'array',
        'arrivedAt' => 'required|date',
        'shipUnloadAt' => 'nullable|date|afterOrEqual:arrivedAt',
        'freeChargeUntil' => 'nullable|date|afterOrEqual:arrivedAt',
        'freePerDiemUntil' => 'nullable|integer|between:0,30',
        'containerNumber' => 'required|regex:/[A-Za-z]{4}\d{7}/',
        'punumber' => 'nullable|string|max:255',
        'pod' => 'nullable|string|max:255',
        'eir' => 'nullable|string|max:255',
        'appointed_at' => 'nullable|date|after:arrivedAt',
        'loaded_at' => 'nullable|date|after:arrivedAt',
        'delivered_at' => 'nullable|date|after:loaded_at',
        'unloaded_at' => 'nullable|date', // TODO: delivered_at 手填，unloaded_at 系统填，如果 delivered_at 晚于当前时间，会导致流程卡住
        'returned_at' => 'nullable|date|after:unloaded_at',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [
            self::STATE_DRAFT,
            self::STATE_SUBMITTED,
            self::STATE_APPOINTED,
            self::STATE_LOADED,
            self::STATE_DELIVERED,
            self::STATE_UNLOADED,
            self::STATE_RETURNED,
            self::STATE_FINISHED,
        ];
        $events = [
            [
                'name'=>'submit' ,
                'from' => self::STATE_DRAFT,
                'to' => self::STATE_SUBMITTED,
                'before' => function () {
                    // 提交后发送对外短链接邮件
                    $this->sendEmail();
                }
            ],
            [
                'name' => 'appoint',
                'from'=>self::STATE_SUBMITTED,
                'to' => self::STATE_APPOINTED,
                'before' => function () {
                    if (empty($this->appointed_at)) {
                        throw new LogicException("预约时间必填");
                    }
                }
            ],
            [
                'name' => 'load',
                'from'=>self::STATE_APPOINTED,
                'to' => self::STATE_LOADED,
                'before' => function () {
                    if (empty($this->loaded_at)) {
                        throw new LogicException("提柜时间必填");
                    }
                    //做余额+信用额度的判断
                    $total  = bcadd($this->getUser()->getCreditAttribute(), $this->getUser()->getBalanceAttribute(), 2);
                    if ($this->getPrice() > floatval($total)) {
                        throw new LogicException("用户当前余额不足");
                    };
                }
            ],
            [
                'name' => 'deliver',
                'from'=>self::STATE_LOADED,
                'to' => self::STATE_DELIVERED,
                'before' => function () {
                    if (empty($this->delivered_at)) {
                        throw new LogicException("请输入送达时间");
                    }
                }
            ],
            [
                'name' => 'unload',
                'from'=>self::STATE_DELIVERED,
                'to' => self::STATE_UNLOADED,
                'before' => function () {
                    if (empty($this->unloaded_at)) {
                        $this->unloaded_at = Carbon::now();
                    }
                }
            ],
            [
                'name' => 'return',
                'from'=>self::STATE_UNLOADED,
                'to' => self::STATE_RETURNED,
                'before' => function () {
                    if (empty($this->returned_at)) {
                        throw new LogicException("请输入还柜时间");
                    }
                }
            ],
            [
                'name' => 'uncharge' ,
                'from' => self::STATE_RETURNED,
                'to' => self::STATE_UNCHARGED,
            ],
            [
                'name' => 'finish' ,
                'from' => [self::STATE_RETURNED,self::STATE_UNCHARGED],
                'to' => self::STATE_FINISHED,
                'before' => function () {
                    if (empty($this->pod)) {
                        throw new LogicException("请上传POD");
                    }
                    if (empty($this->eir)) {
                        throw new LogicException("请上传EIR");
                    }
                    try {
                        $this->getUser()->deduceBalance(
                            0,
                            UserPanelService::CHARGE_MODE_ONCE,
                            $this->formInvoice(UserPanelService::CHARGE_MODE_ONCE),
                            $this->getPrice(),
                            $this->formChargeDetail(),
                            (string)$this->deliverySN,
                            (string)$this->id,
                            $this->chargeTable
                        );
                    } catch (LogicException $e) {
                        throw $e;
                    } finally {
                        if ($this->currentState() == self::STATE_RETURNED) {
                            $this->runEvent('uncharge');
                        }
                    }
                },
            ],
        ];

        $this->createMachine($states, self::STATE_DRAFT, $events);
    }

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->queryId)) {
                throw new LogicException("QueryId未找到");
            }
            $query = TruckQueryOrder::find($model->queryId);
            if (empty($query)) {
                throw new LogicException("询价单未找到");
            }
            if ($model->shipUnloadAt && $model->freeChargeUntil) {
                $free_charge_until = Carbon::parse($model->freeChargeUntil);
                if (Carbon::parse($model->shipUnloadAt)->isAfter($free_charge_until)) {
                    throw new LogicException("卸船时间不能晚于免堆截止时间");
                }
            }
        });
    }

    public static function generateSN($user_id)
    {
        $today = date('ymd');
        $namespace = 'truck_delivery_order' . $user_id . $today;

        $id = str_pad(Incrementer::nextVal($namespace), 3, '0', STR_PAD_LEFT);

        return self::DELIVERY_ORDER_PREFIX . $user_id . $today . $id;
    }

    public function sendEmail()
    {
        // 检查是否可以上传DO文件
        $this->editable('dourl');
        // 将之前生成的code设为无效
        ExternalShortLink::setInValid(TruckDeliveryOrder::class, $this->id);
        $code = ExternalShortLink::genCode();
        $link = ExternalShortLink::create([
            'code' => $code,
            'linkable_id' => $this->id,
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => // 使用前端地址域名
                config('app.frontend_url').
                route('external.truck-delivery-order-detail', [], false).
                "?code=" . $code,
        ]);
        // 发送邮件
        $sender = app(SenderService::class);
        // 使用短链接地址域名
        $short_link = config('services.shortlink.server_uri');
        $link_url = $short_link . "/" . $code;
        if (empty($short_link)) {
            $link_url = route('external.short-link', ['code' =>$code]);
        }
        $data = [
            'url'=> $link_url,
            'user_id' => (string)$this->userId,
            'expire_time' => Carbon::parse($link->valid_before)->format('Y-m-d H:i:s'),
            'timezone' => 'UTC+8' //TODO: 修改时区时要修改此处传参
        ];
        // 邮件标题
        $container_number = $this->containerNumber ?? '-';
        $title = "上传DO【{$container_number}】 / DO, [{$container_number}] upload";
        foreach ($this->emails as $email) {
            $sender->email($email, 'truck-delivery-order', '至美通海外仓客户', $title, $data);
        }
        return $data;
    }

    public function saveDourl($url)
    {
        if ($this->dourl != $url) {
            $tmp = $this->deliveryFiles;
            $tmp[] = [
                'url' => $url,
                'time' => time(),
            ];
            $this->deliveryFiles = $tmp;
            $this->dourl = $url;
        }
    }

    public function updateAndSaveHistory($key, $value)
    {
        $tmp = $this->history_change;
        $old_val = $this->getAttribute($key);
        if (in_array($key, $this->saveHistory) && !empty($old_val) && $value != $old_val) {
            $tmp[$key] = [
                'value' => $old_val,
                'time' => Carbon::now(),
                'host' => $this->adminId
            ];
            $this->history_change = $tmp;
        }
        return $this->setAttribute($key, $value);
    }

    public function editable($key)
    {
        $state = $this->currentState();
        $chk = []; // 不能编辑的字段
        if ($state == self::STATE_DRAFT) {
            $chk = [
                'punumber',
                'pod',
                'eir'
            ];
        } elseif ($state == self::STATE_SUBMITTED) {
            $chk = [
                'queryId',
                'punumber',
                'pod',
                'eir'
            ];
        } elseif ($state == self::STATE_APPOINTED) {
            $chk = [
                'queryId',
                'adminId',
                'pod',
                'eir'
            ];
        } elseif ($state == self::STATE_LOADED) {
            $chk = [
                'queryId',
                'adminId',
                'eir'
            ];
        } elseif ($state == self::STATE_DELIVERED || $state == self::STATE_UNLOADED) {
            $chk = [
                'queryId',
                'adminId',
            ];
        } elseif ($state == self::STATE_RETURNED) {
            $chk = [
                'queryId',
                'adminId',
                'email',
                'arrivedAt',
                'shipUnloadAt',
                'freeChargeUntil',
                'freePerDiemUntil',
            ];
        } elseif ($state == self::STATE_UNCHARGED || $state == self::STATE_FINISHED) {
            throw new LogicException("Order is locked");
        }
        if (!empty($chk) && in_array($key, $chk)) {
            throw new LogicException("Can't edit " . $key . " in " . $state . " state");
        }
        return $this;
    }

    public function requireOverweightFile()
    {
        if (in_array($this->currentState(), [
            self::STATE_DRAFT,
            self::STATE_SUBMITTED,
        ])) {
            // 草稿和已提交状态不检查超重
            return false;
        }
        $chargeTable = $this->chargeTable;
        $is_over_weight = false;
        foreach ($chargeTable as $item) {
            if ($item['name'] == 'TRUCK_TRI-AXLE') {
                $is_over_weight = true;
                break;
            }
            if (starts_with($item['name'], 'TRUCK_OVERWEIGHT')) {
                $is_over_weight =  true;
                break;
            }
        }
        if ($is_over_weight) {
            if (empty($this->extra_files)) {
                return true;
            }
        } else {
            // 不超重清空 extra_files
            $this->extra_files = null;
        }
        return false;
    }
    public function checkDetails()
    {
        if (isset($this->chargeTable['chargeTable'])) {
            throw new LogicException("格式不正确");
        }
        if (!$this->queryOrder) {
            throw new LogicException("未找到关联的询价单");
        }
        $all = config('truck_charge_details');
        $names = array_column($all, 'name');
        $mutex = [];
        // 始终将运费放在第一位,添加必收费用
        $conbined = array_combine(array_column($all, 'name'), $all);
        $truck_drayage = $conbined['TRUCK_DRAYAGE'];
        $truck_drayage['amount'] = 1;
        $truck_drayage['final'] = round($this->queryOrder->drayage, 2);
        $table = [$truck_drayage];
        $charges = array_column($this->chargeTable, 'name');
        $is_over_weight = $this->queryOrder->isOverWeight();
        if (!$is_over_weight && !in_array('TRUCK_CHASSIS', $charges)) {
            $truck_chassis = $conbined['TRUCK_CHASSIS'];
            $truck_chassis['amount'] = 1;
            $truck_chassis['final'] = $truck_chassis['price'];
            $table[] = $truck_chassis;
        }
        if ($is_over_weight && !in_array('TRUCK_TRI-AXLE', $charges)) {
            $truck_tri_axle = $conbined['TRUCK_TRI-AXLE'];
            $truck_tri_axle['amount'] = 1;
            $truck_tri_axle['final'] = $truck_tri_axle['price'];
            $table[] = $truck_tri_axle;
        }
        // 询价单中的柜型
        $query_std = $this->queryOrder->getContainerStd();
        foreach ($this->chargeTable as $item) {
            $key = $item['name'];
            if ($key == 'TRUCK_DRAYAGE') {
                continue;
            }
            $found = array_search($key, $names);
            if (false === $found) {
                throw new LogicException("未找到费用项目: $key");
            }
            if (!isset($item['final'])) {
                throw new LogicException("传入的扣费项目:{$item['name']}不正确");
            }
            $tmp = $all[$found];
            if (!$is_over_weight && $key == 'TRUCK_CHASSIS') {
                if (intval($item['amount']) < 1 || intval($item['final']) < 0) {
                    $item['amount'] = 1;
                    $item['final'] = $tmp['price'];
                }
            }
            if ($is_over_weight && $key == 'TRUCK_TRI-AXLE') {
                if (intval($item['amount']) < 1 || intval($item['final']) < 0) {
                    $item['amount'] = 1;
                    $item['final'] = $tmp['price'];
                }
            }
            if ($item['final'] > 0) {
                if (in_array($key, $mutex)) {
                    throw new LogicException("扣费项目:{$tmp['cn']}与已有项目冲突");
                }
                if (starts_with($key, 'TRUCK_HAZMATSURCHARGE')) {
                    // 检查危险品柜型与实际是否相符
                    $hazmat_std = substr($key, -2);
                    if ($hazmat_std != $query_std && $query_std != 'Other') {
                        throw new LogicException("扣费项目:{$tmp['cn']}与柜型不符");
                    }
                }
                if (starts_with($key, 'TRUCK_OVERWEIGHT')) {
                    // 检查超重柜型与实际是否相符
                    $overweight_std = substr($key, 17, 2);
                    if ($overweight_std != $query_std && $query_std != 'Other') {
                        throw new LogicException("扣费项目:{$tmp['cn']}与柜型不符");
                    }
                }
                $round_final = round($item['final'], 2);
                if ($tmp['price'] > 0 && isset($item['amount']) && $item['amount'] > 0) {
                    $tmp['amount'] = intval($item['amount']);
                    if ($tmp['amount'] > 100 || $round_final > 100000) {
                        throw new LogicException("扣费项目{$tmp['cn']}填写有误");
                    }
                    $calculated_final = round($tmp['amount'] * $tmp['price'], 2);
                    if ($calculated_final <= 0) {
                        throw new LogicException("扣费项目:{$tmp['cn']}总价必须大于0");
                    }
                    if ($calculated_final != $round_final) {
                        throw new LogicException("扣费项目:{$tmp['cn']}总价有误");
                    }
                }
                $tmp['final'] = $round_final;
                $mutex = array_merge($mutex, $tmp['mutex']);
                // 只显示 当前扣费项目
                $table[] = $tmp;
            }
        }
        $this->chargeTable = $table;
        $this->diffChanges($table);
        return $this;
    }

    public function diffChanges($input = [])
    {
        $charge_names = "";
        $origin = $this->getOriginal('chargeTable') ?? [];
        $origin_names = array_column($origin, 'name');
        $new_names = array_column($input, 'name');
        $origin_hash = array_combine($origin_names, $origin);
        $new_hash = array_combine($new_names, $input);

        $added = [];
        $deleted = [];

        // 已有名目中变动的
        foreach ($origin_hash as $origin_name => $origin_value) {
            if (isset($new_hash[$origin_name])) {
                $new_value = $new_hash[$origin_name];
                if ($origin_value['final'] > $new_value['final']) {
                    $deleted[] = $origin_value['cn'] . max($origin_value['amount'] - $new_value['amount'], 1) . $origin_value['unit'];
                } elseif ($origin_value['final'] < $new_value['final']) {
                    $added[] = $origin_value['cn'] . max($new_value['amount'] - $origin_value['amount'], 1) . $origin_value['unit'];
                }
            } else {
                $deleted[] = $origin_value['cn'] . max($origin_value['amount'], 1) . $origin_value['unit'];
            }
        }
        // 新增的名目
        foreach ($new_hash as $name => $value) {
            if (!isset($origin_hash[$name])) {
                $added[] = $value['cn'] . max($value['amount'], 1) . $value['unit'];
            }
        }
        if (count($added)> 0) {
            $charge_names .= "新增" .join("、", $added). "，";
        }
        if (count($deleted)> 0) {
            $charge_names .= "删除" .join("、", $deleted). "，";
        }
        if ($charge_names !== "") {
            MessageHelper::sendMessage('truck_delivery_change', $this->userId, [
                'delivery_sn' => $this->deliverySN,
                'charge_total' => $this->getPrice(),
                'charge_names' => rtrim($charge_names, "，")
            ]);
        }
    }

    public function getPrice()
    {
        $sum = '0';
        foreach ($this->chargeTable as $item) {
            $sum = bcadd($sum, strval($item['final']), 2);
        }
        return floatval($sum);
    }

    public function formInvoice($mode)
    {
        $invoices = [];
        foreach ($this->chargeTable as $item) {
            $name = $item['name'];
            if (starts_with($name, 'TRUCK_OVERWEIGHT')) {
                $name = 'TRUCK_OVERWEIGHT';
            }
            if (starts_with($name, 'TRUCK_HAZMATSURCHARGE')) {
                $name = 'TRUCK_HAZMATSURCHARGE';
            }
            $invoices[] = [
                "name" => $name,
                "plan_amount" => $item['final'],
                "charged_at" => Carbon::now("UTC"),
                "identifier_type" => (string)self::class,
                "identifier" => $this->id,
                "mode" => $mode,
            ];
        }
        return $invoices;
    }

    public function formChargeDetail()
    {
        $detail = '卡车服务扣费,';
        foreach ($this->chargeTable as $item) {
            $detail .= $item['cn'];
            $detail .= ":";
            $detail .= $item['final'];
            $detail .= ",";
        }
        return rtrim($detail, ',');
    }

    public function getEmailsAttribute()
    {
        return explode(',', $this->email);
    }

    public function getSubtotalAttribute()
    {
        return $this->getPrice();
    }

    public function queryOrder()
    {
        return $this->belongsTo(TruckQueryOrder::class, 'queryId');
    }

    public function admin()
    {
        return $this->belongsTo(AdminUser::class, 'adminId');
    }

    public function getUser()
    {
        $user = User::find($this->userId);
        if (!$user) {
            throw new LogicException("您的访问数据权限不足");
        }
        return $user;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'userId');
    }
    public function links()
    {
        return $this->morphMany(ExternalShortLink::class, 'linkable');
    }
}
