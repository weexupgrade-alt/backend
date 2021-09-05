<?php

namespace App;

use App\Exceptions\UserStatementException;
use App\Interfaces\RoleUserContract;
use App\Services\UserPanelService;
use App\Services\WeChatService;
use App\Traits\RoleUser;
use Carbon\Carbon;
use Illuminate\Notifications\Notifiable;
use Overtrue\Pinyin\Pinyin;
use OwenIt\Auditing\Contracts\Auditable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends AuthenticatableUser implements RoleUserContract, Auditable, JWTSubject
{
    use \OwenIt\Auditing\Auditable;
    use Notifiable;
    use RoleUser;

    const ERP_MABANG = 'MBang';
    const ERP_DIANXIAOMI = 'DXM';
    const ERP_SHOPELF = 'ShopElf';
    const ERP_SAIHE = 'IRBox';
    const ERP_TONGTU = 'TTool';
    const ERP_ECPP = 'ECPP';
    const ERP_YICANG = 'ECang';
    const ERP_SDGJ = 'SDGJ';
    const ERP_IOTEASY = 'IOTEASY';
    const ERP_NETSUITE = 'Netsuite';
    const ERP_SELLERBOOT = 'SellerBoot';
    const ERP_JSTERP = 'JSTERP';
    const ERP_YAYI = 'YAYI';
    const ERP_JH = 'JH';
    const ERP_HLT = 'HLT';

    const SALES_WAYFAIR = 'wayfair';
    const SALES_WALMART = 'walmart';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'username',
        'email',
        'password',
        'address',
        'mobile_country_code',
        'mobile',
        'phone',
        'name',
        'email_verify',
        'email_verify_token',
        'recommend_user_id',
        'recommend_reward_status',
        'erp_account_id',
        'erp_access_token',
        'default_warehouse',
        'state',
        'state_comment',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'discounts' => 'array',
        'in_review_discounts' => 'array',
    ];

    protected $appends = ['name_to_string'];

    public function scopeCanAssignUser($query, $admin_id)
    {
        return $query
            ->whereNull('admin_user_id')
            ->orWhere('admin_user_id', $admin_id)
            ->orWhereDoesntHave('admin_user');
    }

    public function outboundOrders()
    {
        return $this->hasMany(OutboundOrder::class)->where(
            'warehouse_id',
            $this->default_warehouse
        );
    }

    public function bulkOutboundOrders()
    {
        return $this->hasMany(BulkOutboundOrder::class)->where(
            'warehouse_id',
            $this->default_warehouse
        );
    }

    public function warehouseEntries()
    {
        return $this->hasMany(WarehouseEntry::class)->where(
            'warehouse_id',
            $this->default_warehouse
        );
    }

    public function handleItems()
    {
        return $this->morphMany(WarehouseHandleItem::class, 'handleable');
    }

    public function profits()
    {
        return $this->hasMany(UserManagerProfit::class);
    }

    public function commodities()
    {
        return $this->hasMany(Commodity::class);
    }

    public function bulkCommodities()
    {
        return $this->hasMany(BulkCommodity::class);
    }

    public function admin_user()
    {
        return $this->belongsTo(AdminUser::class);
    }

    public function getNameToStringAttribute()
    {
        return $this->nameToString();
    }

    /**
     * 将名称转为英文.
     */
    public function nameToString()
    {
        if ($this->name) {
            $converter = new Pinyin();
            $charArrays = $converter->convert($this->name);

            return collect($charArrays)
                ->map(function ($char) {
                    return strtoupper(substr($char, 0, 1));
                })
                ->implode('');
        } else {
            return $this->id;
        }
    }

    public static function supportERP()
    {
        // 用户使用第三方ERP
        $erpNames = [
            static::ERP_MABANG,
            static::ERP_DIANXIAOMI,
            static::ERP_SHOPELF,
            static::ERP_SAIHE,
            static::ERP_TONGTU,
            static::ERP_ECPP,
            static::ERP_YICANG,
            static::ERP_SDGJ,
            static::ERP_IOTEASY,
            static::ERP_NETSUITE,
            static::ERP_SELLERBOOT,
            static::ERP_JSTERP,
            static::ERP_YAYI,
            // static::ERP_JH,
            static::ERP_HLT,
        ];

        // 用户自建ERP
        $users = [
            82115,
            81712,
            82141,
            81848,
            81999,
            82085,
        ];

        if (Helper::isStaging()) {
            $erpNames[] = 'Other';
        }

        return array_merge($erpNames, $users);
    }

    public static function isERPSupported($name)
    {
        return in_array($name, static::supportERP());
    }

    public function changeableUserStates()
    {
        return ['unsubmit', 'disabled'];
    }

    public function discountReviewState()
    {
        switch ($this->discounts_review_state) {
            case 'in_review':
                return '等待审核';
            case 'unsubmit':
                return '未提交';
            case 'reviewed':
                return '已审核';
        }

        return '-';
    }

    public function statements()
    {
        return $this->hasMany(UserStatement::class);
    }

    public function discounts()
    {
        return $this->hasOne(UserDiscount::class);
    }

    public function profitRecords()
    {
        return $this->hasMany(ProfitRecord::class);
    }

    public function creditPlusAmount()
    {
        return $this->credit + $this->balance;
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public function hasPermission($permission)
    {
        return true;
    }

    public function hasEnoughAmount($amount)
    {
        return $this->creditPlusAmount() >= $amount;
    }

    public function getDiscount($shippingChannelKey, $discountTypeKey)
    {
        $discounts = $this->discounts;

        if (isset($discounts[$discountTypeKey])) {
            return $discounts[$discountTypeKey];
        } else {
            return null;
        }
    }

    public function updateDiscount($discounts, $submitterId)
    {
        $this->in_review_discounts = $discounts;
        $this->discounts_review_state = 'in_review';
        $this->discounts_submitter_id = $submitterId;
        $this->discounts_submit_at = Carbon::now();
        $this->save();
    }

    public function reviewDiscount($reviewerId)
    {
        $this->discounts = $this->in_review_discounts;
        $this->discounts_review_state = 'reviewed';
        $this->discounts_reviewer_id = $reviewerId;
        $this->discounts_review_at = Carbon::now();
        $this->save();
    }

    protected function notifyInsufficientBalance()
    {
        $namespace = 'insufficient_balance_send' . $this->id;
        if (!Setting::get($namespace, false)) {
            MessageHelper::createInsufficientBalanceMessage($this);
        }
    }

    // TODO 计扣费服务迁移 防止依赖异常 临时方法
    public function deduceBalanceQuietly($amount, $remark, $orderId = null, $meta = null)
    {
        return $this->deduceBalance($amount, $remark, $orderId, $meta, true);
    }

    //扣减余额 生成流水记录
    public function deduceBalance($amount, $remark, $orderId = null, $meta = null, $noThrow = false)
    {
        return \DB::transaction(function () use ($amount, $remark, $orderId, $meta, $noThrow) {
            $user = self::where('id', $this->id)
                ->lockForUpdate()
                ->first();

            $beforeAmount = $user->balance;
            $afterAmount = $user->balance - $amount;

            if (!$this->hasEnoughAmount($amount)) {
                MessageHelper::createInsufficientBalanceDelivery($this->id, $beforeAmount, $orderId, $amount);

                if ($noThrow) {
                    return false;
                }

                throw new UserStatementException(__('exceptions.deduce-balance-failed', ['beforeAmount' => $beforeAmount, 'credit' => $this->credit, 'amount' => $amount, 'remark' => $remark]));
            }

            // 保存新余额
            $this->balance = $user->balance = $afterAmount;
            $user->save();

            // 余额少于用户设置
            $userSettingLowerThan = $this->balance_lower_than;
            if ($userSettingLowerThan && $afterAmount < $userSettingLowerThan) {
                MessageHelper::createLowerThanBalanceMessage(
                    $this->id,
                    $userSettingLowerThan
                );
            }

            $statement = new UserStatement();
            $statement->beforeAmount = $beforeAmount;
            $statement->afterAmount = $afterAmount;
            $statement->out = $amount;
            $statement->remark = $remark;
            $statement->user_id = $this->id;
            $statement->meta = $meta;

            if (isset($orderId)) {
                $statement->order_id = $orderId;
            }

            $statement->save();

            return true;
        }, 3);
    }

    //扣减余额 生成流水记录
    public function deduceBalanceV1($amount, $remark, $orderId = null, $meta = null, $noThrow = false)
    {
        return \DB::transaction(function () use ($amount, $remark, $orderId, $meta, $noThrow) {
            $beforeAmount = $this->balance;
            $afterAmount = $this->balance - $amount;

            if (!$this->hasEnoughAmount($amount)) {
                MessageHelper::createInsufficientBalanceDelivery($this->id, $beforeAmount, $orderId, $amount);

                if ($noThrow) {
                    return false;
                }

                throw new UserStatementException(__('exceptions.deduce-balance-failed', ['beforeAmount' => $beforeAmount, 'credit' => $this->credit, 'amount' => $amount, 'remark' => $remark]));
            }

            // 保存新余额
            $this->balance = $afterAmount;
            $this->save();

            // 余额少于用户设置
            $userSettingLowerThan = $this->balance_lower_than;
            if ($userSettingLowerThan && $afterAmount < $userSettingLowerThan) {
                MessageHelper::createLowerThanBalanceMessage(
                    $this->id,
                    $userSettingLowerThan
                );
            }

            $statement = new UserStatement();
            $statement->beforeAmount = $beforeAmount;
            $statement->afterAmount = $afterAmount;
            $statement->out = $amount;
            $statement->remark = $remark;
            $statement->user_id = $this->id;
            $statement->meta = $meta;

            if (isset($orderId)) {
                $statement->order_id = $orderId;
            }

            $statement->save();

            return true;
        });
    }

    //增加余额 生成流水记录
    public function addBalance($amount, $remark, $orderId = null)
    {
        \DB::transaction(function () use ($amount, $remark, $orderId) {
            $user = self::where('id', $this->id)
                ->lockForUpdate()
                ->first();

            $beforeAmount = $user->balance;
            $afterAmount = $user->balance + $amount;

            $this->balance = $user->balance = $afterAmount;
            $user->save();

            $statement = new UserStatement();
            $statement->beforeAmount = $beforeAmount;
            $statement->afterAmount = $afterAmount;
            $statement->in = $amount;
            $statement->remark = $remark;
            $statement->user_id = $this->id;
            $statement->order_id = $orderId ?? null;
            $statement->save();

            // 清理账单
            $bills = UserBill::where('user_id', $this->id)
                ->where('status', 0)
                ->get();
            $this->payUserBills($bills);
        });

        try {
            $wxUser = WxUser::where('user_id', $this->id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();
                $params = [
                    'first' => ['value' => '支付成功'],
                    'keyword1' => '',
                    'keyword2' => ['value' => $amount],
                    'keyword3' => [
                        'value' => Carbon::now()->toDateTimeString(),
                    ],
                ];

                $templateId = config('weixin.template.pay_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::WriteLog('send_error', 'rp:' . $exception->getMessage());
        }
    }

    public function payUserBills($bills)
    {
        if (!$bills) {
            return;
        }

        $credit = $this->creditPlusAmount();

        foreach ($bills as $bill) {
            $user = self::where('id', $this->id)
                ->lockForUpdate()
                ->first();

            $beforeAmount = $user->balance;
            $afterAmount = $user->balance - $bill->amount;

            if ($credit < $bill->amount) {
                continue;
            }

            $credit -= $bill->amount;

            $bill->status = 1;
            $bill->save();

            $user->balance = $afterAmount;
            $user->save();

            $statement = new UserStatement();
            $statement->beforeAmount = $beforeAmount;
            $statement->afterAmount = $afterAmount;
            $statement->out = $bill->amount;
            $statement->remark = $bill->remark . '。欠费账单编号：' . $bill->id;
            $statement->user_id = $user->id;
            $statement->save();
        }
    }

    //增加余额 生成流水记录
    public function addBalanceV1($amount, $remark, $orderId = null)
    {
        \DB::transaction(function () use ($amount, $remark, $orderId) {
            $user = self::where('id', $this->id)
                ->lockForUpdate()
                ->first();

            $beforeAmount = $user->balance;
            $afterAmount = $user->balance + $amount;

            $user->balance = $afterAmount;
            $user->save();

            $statement = new UserStatement();
            $statement->beforeAmount = $beforeAmount;
            $statement->afterAmount = $afterAmount;
            $statement->in = $amount;
            $statement->remark = $remark;
            $statement->user_id = $this->id;
            $statement->order_id = $orderId ?? null;
            $statement->save();

            // 清理账单
            $bills = UserBill::where('user_id', $this->id)
                ->where('status', 0)
                ->get();
            $this->payUserBillsV1($bills);
        });

        try {
            $wxUser = WxUser::where('user_id', $this->id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();
                $params = [
                    'first' => ['value' => '支付成功'],
                    'keyword1' => '',
                    'keyword2' => ['value' => $amount],
                    'keyword3' => [
                        'value' => Carbon::now()->toDateTimeString(),
                    ],
                ];

                $templateId = config('weixin.template.pay_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::WriteLog('send_error', 'rp:' . $exception->getMessage());
        }
    }

    public function payUserBillsV1($bills)
    {
        if (!$bills) {
            return;
        }

        $credit = $this->creditPlusAmount();

        foreach ($bills as $bill) {
            $beforeAmount = $this->balance;
            $afterAmount = $this->balance - $bill->amount;

            if ($credit < $bill->amount) {
                continue;
            }

            $credit -= $bill->amount;

            $bill->status = 1;
            $bill->save();

            $this->balance = $afterAmount;
            $this->save();

            $statement = new UserStatement();
            $statement->beforeAmount = $beforeAmount;
            $statement->afterAmount = $afterAmount;
            $statement->out = $bill->amount;
            $statement->remark = $bill->remark . '。欠费账单编号：' . $bill->id;
            $statement->user_id = $this->id;
            $statement->save();
        }
    }

    public function getProfitOfAllType($type, $year, $month, $rate = 1)
    {
        return null;
    }

    public function unreadMessageCount()
    {
        $messageServer = app('message_server')->getUnreadMessageCount($this->id);

        return $messageServer ? $messageServer['data'] : 0;
    }

    public function unreadMessages($limit)
    {
        $messageServer = app('message_server')->getUnreadMessage($this->id, 'main', 1, $limit);

        return $messageServer ? $messageServer['data'] : 0;
    }

    public function messageIdentification()
    {
        return $this->id;
    }

    public function isMws()
    {
        return MwsAccount::where('status', 1)
            ->where('user_id', $this->id)
            ->count();
    }

    public function sendRecommendRewardIfNeeded()
    {
        if (
            $this->recommend_user_id > 0 &&
            $this->recommend_reward_status == 0
        ) {
            $amount = $this->orderConsume();

            if ($amount >= 500) {
                $this->sendReward();
            }
        }
    }

    public function orderConsume()
    {
        return UserStatement::where('user_id', $this->id)
            ->where('order_id', '>', 0)
            ->sum('out');
    }

    public function sendReward()
    {
        $user = User::find($this->recommend_user_id);
        if ($user) {
            $user->addBalance(
                50,
                '感谢使用至美通海外仓的服务，同时为了感谢您的支持，已向您的账户中发送$50的奖励，谢谢'
            );
            $this->recommend_reward_status = 1;
            $this->save();

            MessageHelper::sendRewardNotice($user->id);
        }
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.users.full-access',
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        self::created(function ($model) {
            $panel = new UserPanelService();
            $panel->createUser($model);
        });
    }
}
