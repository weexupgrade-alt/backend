<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;
use App\Traits\StateMachine;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use App\User;
use App\AdminUser;
use App\Incrementer;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\Redis;

class TruckQueryOrder extends Model implements Auditable
{
    use AuditableTrait;
    use StateMachine;
    use HasSnowflakePrimary;

    public const STATE_DRAFT = 'draft';
    public const STATE_QUERING = 'quering';
    public const STATE_AUTO_RESPONSED = 'auto_responsed';
    public const STATE_ANSWERED = 'answered';
    public const STATE_USED = 'used';
    public const STATE_OUTDATED = 'outdated';

    public const QUERY_ORDER_PREFIX = 'TQ';
    public const QUERY_DIFF_BETWEEN_DATES = 28; // 4周
    public const QUERY_TICKET_COUNT = 5;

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
    public static $rules =[
        'dock' => 'required|string|max:63',
        'country' => 'required|string|max:4',
        'city' => 'required|string|max:63',
        'state' => 'required|string|max:63',
        'zipcode' => 'required|numeric|gt:0',
        'address' => 'required|string|max:255',
        'containerStandard' => 'required|alpha_num',
        'host_remark' => 'nullable|string|max:255',
        'client_remark' => 'nullable|string|max:255',
        'isDangerous' => 'required|boolean',
        'liveOrDrop' => 'required|in:live,drop',
        'weight' => 'required|numeric|between:0,32767',
        'entryCount' => 'numeric|between:0,32767',
        'warehouseId' => 'nullable|numeric|gt:0',
        'validBefore' => 'nullable|date|after:today',
        'predictedDeliveryStart' => 'nullable|date|after_or_equal:today',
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
                'after' => function () {
                    $piers = config('truck_dock_pier');
                    if (isset($piers[$this->dock]) && $piers[$this->dock]) {
                        $auto_respond = config('truck_drayage_auto_respond');
                        if (isset($auto_respond[$this->zipcode])) {
                            $this->drayage = $auto_respond[$this->zipcode];
                            $this->validBefore = $this->predictedDeliveryEnd;
                            $this->runEvent('auto_response');
                        }
                    }
                }
            ],
            [
                'name'=>'auto_response' ,
                'from' => self::STATE_QUERING,
                'to' => self::STATE_AUTO_RESPONSED,
            ],
            [
                'name'=>'answer' ,
                'from' => [self::STATE_QUERING,self::STATE_AUTO_RESPONSED],
                'to' => self::STATE_ANSWERED,
            ],
            [
                'name'=>'use' ,
                'from' => [self::STATE_ANSWERED,self::STATE_AUTO_RESPONSED],
                'to' => self::STATE_USED,
            ],
            [
                'name'=>'outdate' ,
                'from' => [self::STATE_QUERING,self::STATE_AUTO_RESPONSED,self::STATE_ANSWERED],
                'to' => self::STATE_OUTDATED,
            ],
        ];

        $this->createMachine($states, self::STATE_DRAFT, $events);
    }

    public function stateColumn()
    {
        // 避免与 州 state 冲突
        return 'status';
    }

    public static function checkOutdated()
    {
        $outdated_key = 'TRUCK_QUERY_OUTDATED';
        $check = Redis::get($outdated_key);
        if (empty($check)) {
            $now = Carbon::now();
            // 每小时触发一次过期检查
            Redis::set($outdated_key, 1);
            Redis::expire($outdated_key, $now->addHour()->diffInSeconds());
            self::where('validBefore', '<', $now)
            ->whereIn('status', [self::STATE_ANSWERED, self::STATE_AUTO_RESPONSED])
            ->update(['status' => self::STATE_OUTDATED]);
        }
    }

    public static function generateSN($user_id)
    {
        $today = date('ymd');
        $namespace = 'truck_query_order' . $user_id . $today;

        $id = str_pad(Incrementer::nextVal($namespace), 3, '0', STR_PAD_LEFT);

        return self::QUERY_ORDER_PREFIX . $user_id . $today . $id;
    }

    public function fillDefault()
    {
        if (empty($this->userId)) {
            throw new LogicException("userId is required");
        }
        if (empty($this->querySN)) {
            $this->querySN = self::generateSN($this->userId);
        }
        if (empty($this->entryCount)) {
            $this->entryCount = 1;
        }
        if (empty($this->predictedDeliveryStart)) {
            $this->predictedDeliveryStart = Carbon::now();
        }
        if (empty($this->predictedDeliveryEnd)) {
            $this->predictedDeliveryEnd = Carbon::now()->addWeeks(4);
        }
        return $this;
    }
    public function checkDate()
    {
        $start = Carbon::parse($this->predictedDeliveryStart);
        $end = Carbon::parse($this->predictedDeliveryEnd);
        $diffDays = $start->diffInDays($end);
        if ($diffDays > self::QUERY_DIFF_BETWEEN_DATES) {
            throw new LogicException("predicted delivery start and end date must be within 4 weeks");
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
        $now = Carbon::now();
        if ($now->greaterThan($this->validBefore)) {
            if ($this->currentState() !== self::STATE_OUTDATED) {
                $this->runEvent('outdate');
            }
            throw new LogicException('该报价已过期');
        };
        $usedCount = TruckDeliveryOrder::where('queryId', $this->id)->count();
        if ($usedCount >= $this->entryCount) {
            throw new LogicException('该报价单已被使用');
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

    public function getChargeItemsAttribute()
    {
        $chargeItems = config('truck_charge_details');
        foreach ($chargeItems as &$item) {
            if ($item['name'] == 'TRUCK_DRAYAGE') {
                $item['price'] = $this->drayage;
                $item['number'] = 1;
                $item['final'] = $this->drayage;
                break;
            }
        }
        return $chargeItems;
    }
}
