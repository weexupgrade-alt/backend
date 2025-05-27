<?php

namespace App\Models;

use App\AdminUser;
use App\ChargeDetail;
use App\Exceptions\LogicException;
use App\Helper;
use App\Incrementer;
use App\MessageHelper;
use App\Services\Business\Charge\Manager\TruckDeliveryOrderManager;
use App\Services\Internal\Sender\SenderService;
use App\Traits\ChargeTable;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\TruckDeliveryOrder
 *
 * @property int $id
 * @property string $deliverySN
 * @property int $queryId
 * @property int|null $adminId
 * @property int $userId
 * @property string $email
 * @property string $state
 * @property array|null $deliveryFiles
 * @property array|null $chargeTable
 * @property string|null $dourl
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $arrivedAt
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $shipUnloadAt
 * @property \Illuminate\Support\Carbon|null $freeChargeUntil
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $containerNumber
 * @property string|null $punumber
 * @property string|null $pod Proof Of Delivery
 * @property string|null $eir Equipment Interchange Receipt
 * @property string|null $freePerDiemUntil
 * @property \Illuminate\Support\Carbon|null $appointed_at
 * @property \Illuminate\Support\Carbon|null $loaded_at
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $delivered_at
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $unloaded_at
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $returned_at
 * @property array|null $history_change
 * @property array|null $extra_files
 * @property array|null $saved_charges 创建送货单的当下时间的费用信息
 * @property string $currency 多币种参数
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read AdminUser|null $admin
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $emails
 * @property-read mixed $old_charge_table
 * @property-read mixed $subtotal
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\ExternalShortLink[] $links
 * @property-read int|null $links_count
 * @property-read \App\Models\TruckQueryOrder|null $queryOrder
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read User|null $user
 */
class TruckDeliveryOrder extends Model implements Auditable
{
    use ChargeTable;
    use StateMachine;
    use AuditableTrait;
    use HasSnowflakePrimary;
    use CurrencyStorage;
    use SoftDeletes;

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



    protected $chargeManager;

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
        'saved_charges' => 'array',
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
                'name' => 'submit' ,
                'from' => self::STATE_DRAFT,
                'to' => self::STATE_SUBMITTED,
                'before' => function () {
                    // 提交后发送对外短链接邮件
                    $this->sendEmail();
                    // 保存价格表
                    $this->saveDefaultCharges();
                }
            ],
            [
                'name' => 'appoint',
                'from' => self::STATE_SUBMITTED,
                'to' => self::STATE_APPOINTED,
                'before' => function () {
                    $this->canRunAppointEvent();
                }
            ],
            [
                'name' => 'load',
                'from' => self::STATE_APPOINTED,
                'to' => self::STATE_LOADED,
                'before' => function () {
                    $this->canRunLoadEvent();
                }
            ],
            [
                'name' => 'deliver',
                'from' => self::STATE_LOADED,
                'to' => self::STATE_DELIVERED,
                'before' => function () {
                    $this->canRunDeliverEvent();
                }
            ],
            [
                'name' => 'unload',
                'from' => self::STATE_DELIVERED,
                'to' => self::STATE_UNLOADED,
                'before' => function () {
                    $this->canRunUnloadEvent();
                }
            ],
            [
                'name' => 'return',
                'from' => self::STATE_UNLOADED,
                'to' => self::STATE_RETURNED,
                'before' => function () {
                    $this->canRunReturnEvent();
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
                    $this->canRunFinishEvent();
                    $this->charge();
                },
            ],
        ];

        $this->createMachine($states, self::STATE_DRAFT, $events);
    }

    protected static function boot()
    {
        parent::boot();
        self::currencyBoot();
        static::creating(function ($model) {
            if (empty($model->queryId)) {
                throw new LogicException(Helper::trans('truck-delivery-order.boot.query-id-not-found'));
            }
            $query = TruckQueryOrder::find($model->queryId);
            if (empty($query)) {
                throw new LogicException(Helper::trans('truck-delivery-order.boot.query-order-not-found'));
            }
            if ($model->shipUnloadAt && $model->freeChargeUntil) {
                $freeChargeUntil = Carbon::parse($model->freeChargeUntil);
                if (Carbon::parse($model->shipUnloadAt)->isAfter($freeChargeUntil)) {
                    throw new LogicException(Helper::trans('truck-delivery-order.boot.unload-time-after-free-storage'));
                }
            }
        });
    }
    protected function saveDefaultCharges()
    {
        $this->saved_charges = $this->queryOrder->chargeItems;
        $this->save();
    }

    public function canRunAppointEvent()
    {
        if (empty($this->appointed_at)) {
            throw new LogicException(Helper::trans('truck-delivery-order.can-run-appoint-event.appointment-time-required'));
        }
    }
    public function canRunLoadEvent()
    {
        if (empty($this->loaded_at)) {
            throw new LogicException(Helper::trans('truck-delivery-order.can-run-load-event.load-time-required'));
        }
        //做余额+信用额度的判断
        $total  = bcadd($this->getUser()->getCreditAttribute(), $this->getUser()->getBalanceAttribute(), 2);
        if ($this->getPrice() > floatval($total)) {
            throw new LogicException(Helper::trans('truck-delivery-order.can-run-load-event.insufficient-balance'));
        }
    }
    public function canRunDeliverEvent()
    {
        if (empty($this->delivered_at)) {
            throw new LogicException(Helper::trans('truck-delivery-order.can-run-deliver-event.delivery-time-required'));
        }
    }
    public function canRunUnloadEvent()
    {
        if (empty($this->unloaded_at)) {
            $this->unloaded_at = Carbon::now();
        }
    }
    public function canRunReturnEvent()
    {
        if (empty($this->returned_at)) {
            throw new LogicException(Helper::trans('truck-delivery-order.can-run-return-event.return-time-required'));
        }
    }
    public function canRunFinishEvent()
    {
        if (empty($this->pod)) {
            throw new LogicException(Helper::trans('truck-delivery-order.can-run-finish-event.pod-required'));
        }
        if (empty($this->eir)) {
            throw new LogicException(Helper::trans('truck-delivery-order.can-run-finish-event.eir-required'));
        }
    }

    public static function generateSN($userId)
    {
        $today = date('ymd');
        $namespace = 'truck_delivery_order' . $userId . $today;

        $padLength = Incrementer::padLength(3);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);

        return self::DELIVERY_ORDER_PREFIX . $userId . $today . $id;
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
                config('app.frontend_url') .
                route('external.truck-delivery-order-detail', [], false) .
                "?code=" . $code,
        ]);
        // 发送邮件
        $sender = app(SenderService::class);
        // 使用短链接地址域名
        $shortLink = config('services.shortlink.server_uri');
        $linkUrl = $shortLink . "/" . $code;
        if (empty($shortLink)) {
            $linkUrl = route('external.short-link', ['code' => $code]);
        }
        $data = [
            'url' => $linkUrl,
            'user_id' => (string)$this->userId,
            'expire_time' => Carbon::parse($link->valid_before)->format('Y-m-d H:i:s'),
            'timezone' => 'UTC+8' //TODO: 修改时区时要修改此处传参
        ];
        // 邮件标题
        $containerNumber = $this->containerNumber ?? '-';
        $title = "上传DO【{$containerNumber}】 / DO, [{$containerNumber}] upload";
        // 邮件同步发送给操作团队
        $copyTo = config('truck_do_email_copy_to');
        foreach ($copyTo as $copyEmail) {
            $sender->email($copyEmail, 'truck-delivery-order', '至美通海外仓客户', $title, $data);
        }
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
        $oldVal = $this->getAttribute($key);
        if (in_array($key, $this->saveHistory) && !empty($oldVal) && $value != $oldVal) {
            $tmp[$key] = [
                'value' => $oldVal,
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
            throw new LogicException(Helper::trans('truck-delivery-order.editable.order-locked'));
        }
        if (!empty($chk) && in_array($key, $chk)) {
            throw new LogicException(Helper::trans('truck-delivery-order.editable.cannot-edit-in-state', [
                'key' => $key,
                'state' => $state
            ]));
        }
        return $this;
    }

    public function requireOverweightFile()
    {
        if (
            in_array($this->currentState(), [
            self::STATE_DRAFT,
            self::STATE_SUBMITTED,
            ])
        ) {
            // 草稿和已提交状态不检查超重
            return false;
        }
        $chargeTable = $this->chargeTable;
        $isOverWeight = false;
        foreach ($chargeTable as $item) {
            if ($item['name'] == $this->getTriAxleChargeName()) {
                $isOverWeight = true;
                break;
            }
            if (starts_with($item['name'], $this->getOverweightChargeName())) {
                $isOverWeight =  true;
                break;
            }
        }
        if ($isOverWeight) {
            if (empty($this->extra_files)) {
                return true;
            }
        } else {
            // 不超重清空 extra_files
            $this->extra_files = null;
        }
        return false;
    }

    public function getDefaultChargeItems()
    {
        if (is_null($this->currentState()) || $this->isState(self::STATE_DRAFT)) {
            return $this->queryOrder->chargeItems;
        }
        if (empty($this->saved_charges)) {
            throw new LogicException(Helper::trans('truck-delivery-order.get-default-charge-items.invalid-price-table'));
        }
        return $this->saved_charges;
    }
    public function getChargeTable()
    {
        return $this->chargeTable ?? [];
    }
    public function getDrayageItem()
    {
        $item = $this->getChargeItem($this->getDrayageChargeName());
        if (isset($item['cn'])) {
            unset($item['cn']);
        }
        if (isset($item['final'])) {
            unset($item['final']);
        }
        $item['amount'] = 1;
        $item['final_price'] = round($this->queryOrder->drayage, 2);
        return $item; /** @phpstan-ignore-line */
    }
    public function checkDetails()
    {
        if (!is_array($this->chargeTable)) {
            throw new LogicException(Helper::trans('truck-delivery-order.check-details.invalid-format'));
        }
        if (!$this->queryOrder) {
            throw new LogicException(Helper::trans('truck-delivery-order.check-details.query-order-not-found'));
        }
        $mutex = [];
        // 始终将运费放在第一位,添加必收费用
        $table[] = $this->getDrayageItem();
        $charges = array_column($this->chargeTable, 'name');
        $chassisName = $this->queryOrder->isOverWeight() ?
                    $this->getTriAxleChargeName() : $this->getChassisChargeName();
        if (!in_array($chassisName, $charges)) { // 超重必须包含三轴车架费,不超重必须包含车架费
            $item = $this->getChargeItem($chassisName);
            $item['amount'] = 1;
            $item['final_price'] = $item['price'];
            $table[] = $item;
        }
        foreach ($this->chargeTable as $item) {
            $key = $item['name'];
            if ($key == $this->getDrayageChargeName()) {
                continue;
            }
            if ($key == $chassisName && $item['amount'] <= 0) {
                throw new LogicException(Helper::trans('truck-delivery-order.check-details.chassis-fee-cannot-delete'));
            }
            // 最初使用的是 final 作为最终价格
            if (isset($item['final']) && !isset($item['final_price'])) {
                $item['final_price'] = $item['final'];
            }
            // 草稿状态的送货单，如果扣费项目单价出现变动，则更新为新设置的单价和总价
            $merged = $this->checkAndMergeItem($item, $this->isState(self::STATE_DRAFT));
            if (!is_null($merged)) {
                if (in_array($key, $mutex)) {
                    throw new LogicException(Helper::trans('truck-delivery-order.check-details.charge-item-conflict', [
                        'chinese_name' => $merged['chinese_name']
                    ]));
                }
                $mutex = array_merge($mutex, $merged['mutex']);
                // 只显示当前扣费项目
                $table[] = $merged;
            }
        }
        $this->chargeTable = $table;
        $this->diffChanges($table);
        return $this;
    }
    public function getOldChargeTableAttribute()
    {
        $tableItems = $this->chargeTable ?? [];
        foreach ($tableItems as &$item) {
            // 兼容最初版本的参数
            if (isset($item['chinese_name'])) {
                $item['cn'] = $item['chinese_name'];
            }
            if (isset($item['final_price'])) {
                $item['final'] = $item['final_price'];
            }
        }
        return $tableItems;
    }

    public function diffChanges($input = [])
    {
        $chargeNames = "";
        $origin = $this->getOriginal('chargeTable') ?? [];
        $originNames = array_column($origin, 'name');
        $newNames = array_column($input, 'name');
        $originHash = array_combine($originNames, $origin);
        $newHash = array_combine($newNames, $input);

        $added = [];
        $deleted = [];

        // 已有名目中变动的
        foreach ($originHash as $originName => $originValue) {
            if (isset($newHash[$originName])) {
                $newValue = $newHash[$originName];
                if ($originValue['final_price'] > $newValue['final_price']) {
                    $deleted[] = $originValue['chinese_name'] . max($originValue['amount'] - $newValue['amount'], 1)
                                . $originValue['unit'];
                } elseif ($originValue['final_price'] < $newValue['final_price']) {
                    $added[] = $originValue['chinese_name'] . max($newValue['amount'] - $originValue['amount'], 1)
                                . $originValue['unit'];
                }
            } else {
                $deleted[] = $originValue['chinese_name'] . max($originValue['amount'], 1)
                            . $originValue['unit'];
            }
        }
        // 新增的名目
        foreach ($newHash as $name => $value) {
            if (!isset($originHash[$name])) {
                $added[] = $value['chinese_name'] . max($value['amount'], 1) . $value['unit'];
            }
        }
        if (!empty($added)) {
            $chargeNames .= "新增" . join("、", $added) . "，";
        }
        if (!empty($deleted)) {
            $chargeNames .= "删除" . join("、", $deleted) . "，";
        }
        if ($chargeNames !== "") {
            MessageHelper::sendMessage('truck_delivery_change', $this->userId, [
                'delivery_sn' => $this->deliverySN,
                'charge_total' => $this->getPrice(),
                'charge_names' => rtrim($chargeNames, "，")
            ], 'user');
        }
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
            throw new LogicException(Helper::trans('truck-delivery-order.get-user.insufficient-permission'));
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
    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
    public function getDrayageChargeName()
    {
        return TruckDeliveryOrderManager::getChargeName('CHARGE_NAME_TRUCK_DRAYAGE', 'name');
    }
    public function getChassisChargeName()
    {
        return TruckDeliveryOrderManager::getChargeName('CHARGE_NAME_TRUCK_CHASSIS', 'name');
    }
    public function getTriAxleChargeName()
    {
        return TruckDeliveryOrderManager::getChargeName('CHARGE_NAME_TRUCK_TRI_AXLE', 'name');
    }
    public function getHazmatChargeName()
    {
        return TruckDeliveryOrderManager::getChargeName('CHARGE_NAME_TRUCK_HAZMATSURCHARGE', 'name');
    }
    public function getOverweightChargeName()
    {
        return TruckDeliveryOrderManager::getChargeName('CHARGE_NAME_TRUCK_OVERWEIGHT', 'name');
    }
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new TruckDeliveryOrderManager($this);
        }
        return $this->chargeManager;
    }
    public function getOrderId()
    {
        return (string)$this->deliverySN;
    }
    public function charge()
    {
        try {
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => 0]);
            $chargeManager->doCharge();
        } catch (Exception $e) {
            Helper::writeLog('truck-service-error', $e->getMessage());
            throw $e;
        } finally {
            if ($this->currentState() == self::STATE_RETURNED) {
                $this->runEvent('uncharge');
            }
        }
    }
}
