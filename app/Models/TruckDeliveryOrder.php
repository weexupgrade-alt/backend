<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;
use App\Traits\StateMachine;
use App\Traits\HasSnowflakePrimary;
use App\Traits\TruckChargeDetail;
use App\Incrementer;
use App\AdminUser;
use App\User;
use App\Exceptions\LogicException;
use App\Services\UserPanel\UserPanelService;

class TruckDeliveryOrder extends Model implements Auditable
{
    use AuditableTrait;
    use StateMachine;
    use HasSnowflakePrimary;
    use TruckChargeDetail;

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

    protected $appends = ['emails'];

    protected $casts = [
        'deliveryFiles' => 'array',
        'chargeTable' => 'array',
        'arrivedAt' => 'datetime',
        'shipUnloadAt' => 'datetime',
        'freeChargeUntil' => 'datetime',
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
        'eir'
    ];

    public static $rules = [
        'queryId' => 'required|numeric',
        'adminId' => 'nullable|numeric',
        'userId' => 'numeric',
        'email' => 'required',
        'dourl' => 'nullable|string',
        'deliveryFiles' => 'array',
        'chargeTable' => 'array',
        'arrivedAt' => 'required|date',
        'shipUnloadAt' => 'nullable|date|afterOrEqual:arrivedAt',
        'freeChargeUntil' => 'nullable|date|afterOrEqual:arrivedAt',
        'freePerDiemUntil' => 'nullable|date|afterOrEqual:arrivedAt',
        'containerNumber' => 'nullable|string',
        'punumber' => 'nullable|string',
        'pod' => 'nullable|string',
        'eir' => 'nullable|string'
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
            ],
            [
                'name' => 'appoint',
                'from'=>self::STATE_SUBMITTED,
                'to' => self::STATE_APPOINTED,
            ],
            [
                'name' => 'load',
                'from'=>self::STATE_APPOINTED,
                'to' => self::STATE_LOADED,
                'before' => function () {
                    //做余额+信用额度的判断
                    $total  = bcadd($this->user->getCreditAttribute(), $this->user->getBalanceAttribute(), 2);
                    if ($this->getPrice() > floatval($total)) {
                        throw new LogicException('insufficient balance');
                    };
                }
            ],
            [
                'name' => 'deliver',
                'from'=>self::STATE_LOADED,
                'to' => self::STATE_DELIVERED,
            ],
            [
                'name' => 'unload',
                'from'=>self::STATE_DELIVERED,
                'to' => self::STATE_UNLOADED,
            ],
            [
                'name' => 'return',
                'from'=>self::STATE_UNLOADED,
                'to' => self::STATE_RETURNED,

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
                        throw new LogicException("必须上传 pod");
                    }
                    try {
                        $this->user->deduceBalance(
                            0,
                            UserPanelService::CHARGE_MODE_ONCE,
                            $this->formInvoice(UserPanelService::CHARGE_MODE_ONCE),
                            $this->getPrice(),
                            $this->formChargeDetail(),
                            (string)$this->id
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
                throw new LogicException("QueryId is required");
            }
            $query = TruckQueryOrder::find($model->queryId);
            if (empty($query)) {
                throw new LogicException("Query order not found");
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
                'containerNumber',
                'punumber',
                'pod',
                'eir'
            ];
        } elseif ($state == self::STATE_APPOINTED) {
            $chk = [
                'queryId',
                'containerNumber',
                'adminId',
                'email',
                'arrivedAt',
                'shipUnloadAt',
                'freeChargeUntil',
                'freePerDiemUntil',
                'pod',
                'eir'
            ];
        } elseif ($state == self::STATE_LOADED) {
            $chk = [
                'queryId',
                'containerNumber',
                'adminId',
                'email',
                'arrivedAt',
                'shipUnloadAt',
                'freeChargeUntil',
                'freePerDiemUntil',
                'pod',
                'eir'
            ];
        } elseif ($state == self::STATE_DELIVERED || $state == self::STATE_UNLOADED) {
            $chk = [
                'queryId',
                'containerNumber',
                'adminId',
                'email',
                'arrivedAt',
                'shipUnloadAt',
                'freeChargeUntil',
                'freePerDiemUntil',
                'eir'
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

    public function getEmailsAttribute()
    {
        return explode(',', $this->email);
    }

    public function queryOrder()
    {
        return $this->belongsTo(TruckQueryOrder::class, 'queryId');
    }

    public function admin()
    {
        return $this->belongsTo(AdminUser::class, 'adminId');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'userId');
    }
}
