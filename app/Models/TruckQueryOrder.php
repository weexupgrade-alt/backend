<?php

namespace App\Models;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Incrementer;
use App\Services\Business\Charge\Manager\TruckServiceManager;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Redis;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\TruckQueryOrder
 *
 * @property int $id
 * @property string $querySN
 * @property int $userId
 * @property int|null $adminId
 * @property string $country
 * @property string $state
 * @property string $city
 * @property string $zipcode
 * @property string $address
 * @property string $containerStandard
 * @property string|null $warehouseId
 * @property bool $isDangerous
 * @property string $liveOrDrop
 * @property string $status
 * @property string $weight kg
 * @property string $drayage
 * @property int $entryCount
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon $predictedDeliveryStart
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon $predictedDeliveryEnd
 * @property string|null $dock
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $validBefore
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $client_remark 用户备注
 * @property string|null $host_remark HOST备注
 * @property string|null $standard_remark 其他柜型备注
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $dangerous_remark 危险品备注
 * @property-read AdminUser|null $adminUser
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\TruckDeliveryOrder[] $deliveryOrders
 * @property-read int|null $delivery_orders_count
 * @property-read mixed $charge_items
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read User|null $user
 */
class TruckQueryOrder extends Model implements Auditable
{
    use AuditableTrait;
    use StateMachine;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public const STATE_DRAFT = 'draft';
    public const STATE_QUERING = 'quering';
    public const STATE_AUTO_RESPONSED = 'auto_responsed';
    public const STATE_ANSWERED = 'answered';
    public const STATE_USED = 'used';
    public const STATE_OUTDATED = 'outdated';

    public const QUERY_ORDER_PREFIX = 'TQ';
    public const QUERY_DIFF_BETWEEN_DATES = 28; // 4周
    public const QUERY_TICKET_COUNT = 5;
    public const CACHE_OUTEDATED_KEY = Helper::REDIS_KEY_PREFIX . 'TRUCK_QUERY_OUTDATED';

    public const OVERWEIGHT_KG_VALUE = 21772; // 48000lbs = 21772.43kg

    protected $casts = [
        'validBefore' => 'datetime',
        'predictedDeliveryStart' => 'datetime',
        'predictedDeliveryEnd' => 'datetime',
    ];

    protected $fillable = [
        'dock',
        'country',
        'state',
        'city',
        'zipcode',
        'address',
        'containerStandard',
        'standard_remark',
        'client_remark',
        'isDangerous',
        'liveOrDrop',
        'warehouseId',
        'weight', // 单位：kg
        'entryCount',
        'validBefore',
        'predictedDeliveryStart',
        'predictedDeliveryEnd',
    ];
    public static $rules = [
        'dock' => 'required|string|max:30',
        'country' => 'required|string|max:2',
        'city' => 'required|string|max:30',
        'state' => 'required|string|max:2',
        'zipcode' => 'required|alpha_num|between:5,10',
        'address' => 'required|string|max:255',
        'containerStandard' => 'required|in:20GP,40GP,40HQ,45HQ,Other',
        'standard_remark' => 'nullable|required_if:containerStandard,Other|string|max:1024',
        'host_remark' => 'nullable|string|max:1024',
        'client_remark' => 'nullable|string|max:1024',
        'isDangerous' => 'required|boolean',
        'liveOrDrop' => 'required|in:live,drop',
        'weight' => 'required|numeric|between:1000,30000',
        'entryCount' => 'integer|between:1,10000',
        'warehouseId' => 'nullable|numeric|gt:0',
        'validBefore' => 'nullable|date',
        'predictedDeliveryStart' => 'nullable|date',
        'predictedDeliveryEnd' => 'nullable|date|after:predictedDeliveryStart',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [
            self::STATE_DRAFT,
            self::STATE_QUERING,
            self::STATE_AUTO_RESPONSED,
            self::STATE_ANSWERED,
            self::STATE_USED,
            self::STATE_OUTDATED,
        ];
        $events = [
            [
                'name' => 'query',
                'from' => self::STATE_DRAFT,
                'to' => self::STATE_QUERING,
                'before' => function () {
                    $this->canRunQueryEvent();
                    $this->predictedDeliveryEnd = Carbon::parse($this->predictedDeliveryStart)->addWeeks(4);
                },
                'after' => function () {
                    $piers = config('truck_dock_pier');
                    if ($this->containerStandard != 'Other' && isset($piers[$this->dock]) && $piers[$this->dock]) {
                        $autoRespond = config('truck_drayage_auto_respond');
                        if (isset($autoRespond[$this->zipcode])) {
                            $this->drayage = $autoRespond[$this->zipcode];
                            $this->validBefore = $this->predictedDeliveryEnd;
                            $this->runEvent('auto_response');
                        }
                    }
                }
            ],
            [
                'name' => 'auto_response' ,
                'from' => self::STATE_QUERING,
                'to' => self::STATE_AUTO_RESPONSED,
            ],
            [
                'name' => 'answer' ,
                'from' => [self::STATE_QUERING,self::STATE_AUTO_RESPONSED],
                'to' => self::STATE_ANSWERED,
                'before' => function () {
                    $this->canRunAnswerEvent();
                }
            ],
            [
                'name' => 'use' ,
                'from' => [self::STATE_ANSWERED,self::STATE_AUTO_RESPONSED],
                'to' => self::STATE_USED,
            ],
            [
                'name' => 'outdate' ,
                'from' => [self::STATE_QUERING,self::STATE_AUTO_RESPONSED,self::STATE_ANSWERED],
                'to' => self::STATE_OUTDATED,
            ],
        ];

        $this->createMachine($states, self::STATE_DRAFT, $events);
    }
    public function canRunQueryEvent()
    {
        if (empty($this->country)) {
            throw new LogicException(Helper::trans('truck-query-order.can-run-query-event.country-required'));
        }
        if (empty($this->state)) {
            throw new LogicException(Helper::trans('truck-query-order.can-run-query-event.state-required'));
        }
        if (empty($this->city)) {
            throw new LogicException(Helper::trans('truck-query-order.can-run-query-event.city-required'));
        }
        if (Carbon::parse($this->predictedDeliveryStart)->isBefore('now')) {
            throw new LogicException(Helper::trans('truck-query-order.can-run-query-event.delivery-time-after-now'));
        }
    }
    public function canRunAnswerEvent()
    {
        if ($this->drayage <= 0) {
            throw new LogicException(Helper::trans('truck-query-order.can-run-answer-event.drayage-gt-zero'));
        }
        if (Carbon::parse($this->validBefore)->isBefore('now')) {
            throw new LogicException(Helper::trans('truck-query-order.can-run-answer-event.valid-time-after-now'));
        }
    }

    public function stateColumn()
    {
        // 避免与 州 state 冲突
        return 'status';
    }

    public static function matchPiers($piers)
    {
        $list = array_keys(config('truck_dock_pier'));
        foreach ($list as $item) {
            $sublist = explode('/', $item);
            foreach ($sublist as $subitem) {
                $subitemMatch = strtolower(str_replace(" ", "", $subitem));
                $pierMatch = strtolower(str_replace(" ", "", $piers));
                if ($subitemMatch === $pierMatch) {
                    return $item;
                }
            }
        }
        return $piers;
    }

    public static function checkOutdated()
    {
        $check = Redis::get(self::CACHE_OUTEDATED_KEY);
        if (empty($check)) {
            $now = Carbon::now();
            // 每小时触发一次过期检查
            Redis::set(self::CACHE_OUTEDATED_KEY, 1);
            Redis::expire(self::CACHE_OUTEDATED_KEY, $now->addHour()->diffInSeconds());
            self::where('validBefore', '<', $now)
            ->whereIn('status', [self::STATE_ANSWERED, self::STATE_AUTO_RESPONSED])
            ->update(['status' => self::STATE_OUTDATED]);
        }
    }

    public static function generateSN($userId)
    {
        $today = date('ymd');
        $namespace = 'truck_query_order' . $userId . $today;

        $padLength = Incrementer::padLength(3);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);

        return self::QUERY_ORDER_PREFIX . $userId . $today . $id;
    }

    public function fillDefault()
    {
        if (empty($this->querySN)) {
            $this->querySN = self::generateSN($this->userId);
        }
        if (empty($this->entryCount)) {
            $this->entryCount = 1;
        }
        if (empty($this->predictedDeliveryStart)) {
            $this->predictedDeliveryStart = Carbon::now()->addDay(); // 默认填当前时间会导致后面提交时报不能晚于当前时间校验，所以提交时+24小时
        }
        if (empty($this->predictedDeliveryEnd)) {
            $this->predictedDeliveryEnd = Carbon::parse($this->predictedDeliveryStart)->addWeeks(4);
        }
        return $this;
    }
    public function checkDate()
    {
        $start = Carbon::parse($this->predictedDeliveryStart);
        $end = Carbon::parse($this->predictedDeliveryEnd);
        $diffDays = $start->diffInDays($end);
        if ($diffDays > self::QUERY_DIFF_BETWEEN_DATES) {
            throw new LogicException(Helper::trans('truck-query-order.check-date.delivery-time-gap-limit'));
        }
        return $this;
    }
    public function isAnswered()
    {
        return ($this->currentState() == self::STATE_ANSWERED || $this->currentState() == self::STATE_AUTO_RESPONSED);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'userId');
    }

    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class, 'adminId');
    }

    public function deliveryOrders()
    {
        return $this->hasMany(TruckDeliveryOrder::class, 'queryId');
    }

    public function valid()
    {
        if (!$this->isAnswered()) {
            throw new LogicException(Helper::trans('truck-query-order.valid.must-be-answered'));
        }
        $now = Carbon::now();
        if ($now->greaterThan($this->validBefore)) {
            if ($this->currentState() !== self::STATE_OUTDATED) {
                $this->runEvent('outdate');
            }
            throw new LogicException(Helper::trans('truck-query-order.valid.quote-expired'));
        };
        $usedCount = TruckDeliveryOrder::where('queryId', $this->id)->count();
        if ($usedCount >= $this->entryCount) {
            throw new LogicException(Helper::trans('truck-query-order.valid.quote-used'));
        }
    }

    public function checkUse()
    {
        // 已有使用中报价单，不能修改价格
        if ($this->currentState() == self::STATE_AUTO_RESPONSED) {
            $this->runEvent('answer');
        }
        // 询价单 entryCount 对应送货单数量
        $usedCount = TruckDeliveryOrder::where('queryId', $this->id)->count();
        if ($usedCount >= $this->entryCount) {
            $this->runEvent('use');
        }
    }

    public function getContainerStd()
    {
        if ($this->containerStandard == 'Other') {
            return $this->containerStandard;
        }
        $queryStd = substr($this->containerStandard, 0, 2);
        if ($queryStd == '45') {
            $queryStd = '40'; // 45的柜型按40处理
        }
        return $queryStd;
    }

    public function isOverWeight()
    {
        return $this->weight >= self::OVERWEIGHT_KG_VALUE;
    }

    public function getDefaultChargeItems()
    {
        $defaultItems = config('truck_delivery_charge');
        $userService = app('user_panel');
        $warehouseId = $this->warehouseId ?? 0;
        $configItems = $userService->getTruckChargesWithDefault($defaultItems, $this->userId, $warehouseId, 'truck_delivery', $this->dock);
        return empty($configItems) ? $defaultItems : $configItems;
    }

    public function getChargeItemsAttribute()
    {
        $defaultItems = $this->getDefaultChargeItems();
        $chargeItems = [];
        $queryStd = $this->getContainerStd();
        foreach ($defaultItems as $item) {
            if ($item['name'] == $this->getDrayageChargeName()) {
                $item['price'] = $this->drayage;
                $item['amount'] = 1;
                $item['final_price'] = $this->drayage;
            }
            if ($item['name'] == $this->getChassisChargeName()) {
                if ($this->isOverWeight()) {
                    continue;
                } else {
                    $item['amount'] = 1;
                    $item['final_price'] = $item['price'];
                }
            }
            if ($item['name'] == $this->getTriAxleChargeName()) {
                if ($this->isOverWeight()) {
                    $item['amount'] = 1;
                    $item['final_price'] = $item['price'];
                } else {
                    continue;
                }
            }
            if (starts_with($item['name'], $this->getHazmatChargeName())) {
                // 检查危险品柜型与实际是否相符
                $hazmatStd = substr($item['name'], -2);
                if ($hazmatStd != $queryStd && $queryStd != 'Other') {
                    continue;
                }
            }
            if (starts_with($item['name'], $this->getOverweightChargeName())) {
                // 检查超重柜型与实际是否相符
                $overweightStd = substr($item['name'], 17, 2);
                if ($overweightStd != $queryStd && $queryStd != 'Other') {
                    continue;
                }
            }
            // 兼容最初版本的参数
            $item['cn'] = $item['chinese_name'];
            $item['final'] = $item['final_price'];
            $chargeItems[] = $item;
        }
        return $chargeItems;
    }
    public function getDrayageChargeName()
    {
        return TruckServiceManager::getChargeName('CHARGE_NAME_TRUCK_DRAYAGE', 'name');
    }
    public function getChassisChargeName()
    {
        return TruckServiceManager::getChargeName('CHARGE_NAME_TRUCK_CHASSIS', 'name');
    }
    public function getTriAxleChargeName()
    {
        return TruckServiceManager::getChargeName('CHARGE_NAME_TRUCK_TRI_AXLE', 'name');
    }
    public function getHazmatChargeName()
    {
        return TruckServiceManager::getChargeName('CHARGE_NAME_TRUCK_HAZMATSURCHARGE', 'name');
    }
    public function getOverweightChargeName()
    {
        return TruckServiceManager::getChargeName('CHARGE_NAME_TRUCK_OVERWEIGHT', 'name');
    }
}
