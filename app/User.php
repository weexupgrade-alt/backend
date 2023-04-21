<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Mail\UserRegister;
use App\Observers\UserDisableObserver;
use App\Services\UserPanel\UserPanelService;
use App\Services\WeChatService;
use App\Traits\RoleUser;
use Cache;
use Carbon\Carbon;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;
use Overtrue\Pinyin\Pinyin;
use OwenIt\Auditing\Contracts\Auditable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends AuthenticatableUser implements RoleUserContract, Auditable, JWTSubject
{
    use \OwenIt\Auditing\Auditable;
    use Notifiable;
    use RoleUser;

    public const ERP_MABANG = 'Mabang';
    public const ERP_DIANXIAOMI = 'DXM';
    public const ERP_SHOPELF = 'ShopElf';
    public const ERP_SAIHE = 'IRBox';
    public const ERP_TONGTU = 'TTool';
    public const ERP_ECPP = 'ECPP';
    public const ERP_YICANG = 'ECang';
    public const ERP_SDGJ = 'SDGJ';
    public const ERP_IOTEASY = 'IOTEASY';
    public const ERP_NETSUITE = 'Netsuite';
    public const ERP_SELLERBOOT = 'SellerBoot';
    public const ERP_JSTERP = 'JSTERP';
    public const ERP_YAYI = 'YAYI';
    public const ERP_JH = 'JH';
    public const ERP_HLT = 'HLT';
    public const ERP_LINGXING = 'LINGXING';
    public const ERP_S2 = 'S2';
    public const ERP_IKAI = 'IKAI';
    public const ERP_JHERP = 'jherp';
    public const ERP_COFFEE = 'CoffeeErp';
    public const ERP_JUNGLE = 'JUNGLE';
    public const ERP_SOGOODSELLER = 'SOGOODSELLER';
    public const ERP_SISHUN = 'sishun';

    public const SALES_WAYFAIR = 'wayfair';
    public const SALES_WALMART = 'walmart';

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

    public function getUserFromPanel()
    {
        $panel = app('user_panel');
        return $panel->getUser($this->id);
    }

    public function getNameToStringAttribute()
    {
        return $this->nameToString();
    }

    public function getBalanceAttribute()
    {
        $user = $this->getUserFromPanel();
        return $user['balance'];
    }

    public function getCreditAttribute()
    {
        $user = $this->getUserFromPanel();
        return $user['credit'];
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
            static::ERP_LINGXING,
            static::ERP_S2,
            static::ERP_IKAI,
            static::ERP_JHERP,
            static::ERP_COFFEE,
            static::ERP_JUNGLE,
            static::ERP_SOGOODSELLER,
            static::ERP_SISHUN,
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

    public static function overwriteState($id, $state)
    {
        $user = User::find($id);

        if (!$user || $user->state == $state) {
            return false;
        }

        $user->state = $state;
        $user->save();

        return true;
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
        return [
            'employee_token' => $this->employee_token ?: null
        ];
    }

    public function hasPermission($permission)
    {
        return true;
    }

    public function hasEnoughAmount($amount)
    {
        return $this->creditPlusAmount() >= $amount;
    }

    public function getDiscount($warehouseId, $name, $productType, $mode, $path = null)
    {
        $service = app('user_panel');
        return $service->getOneDiscount($this->id, $warehouseId, $name, $productType, $mode, $path);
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

    public function isDisabled()
    {
        $user = $this->getUserFromPanel();
        return (isset($user['status']) && $user['status'] == 'disabled');
    }

    public function isLimited()
    {
        if ($this->isDisabled()) {
            return true;
        }
        $user = $this->getUserFromPanel();
        return (isset($user['status']) && $user['status'] == 'limited' && $user['balance'] < 0);
    }

    //扣减余额 生成流水记录
    public function deduceBalance($warehouseId, $mode, $chargeDetails, $amount, $remark, $orderId = null, $tracking = null, $meta = null, $forceCost = false)
    {
        $panel = app('user_panel');
        $panel->pay($this, $warehouseId, $mode, $chargeDetails, $amount, $orderId, $tracking, $remark, $meta, $forceCost);
    }

    //增加余额 生成流水记录
    public function addBalance($amount, $remark, $isOnline = true, $orderId = null, $meta = null)
    {
        $panel = app('user_panel');
        $panel->charge($this, $amount, $isOnline, $orderId, $remark, $meta);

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
                '感谢使用至美通海外仓的服务，同时为了感谢您的支持，已向您的账户中发送$50的奖励，谢谢',
                false
            );
            $this->recommend_reward_status = 1;
            $this->save();

            MessageHelper::sendRewardNotice($user->id);
        }
    }

    public function sendEmailVerification()
    {
        $url = route('home.verify-email', ['token' => $this->email_verify_token]);
        return Mail::to($this->email)->send(new UserRegister($this, $url));
    }

    /**
     * @param $newEmail
     * @param bool $verified 是否一同设置为已通过邮箱验证
     * @throws \Throwable
     */
    public function changeEmail($newEmail, $verified = true)
    {
        \DB::transaction(function () use ($newEmail, $verified) {
            $this->email = $newEmail;
            $verified && $this->email_verify = 1;
            $this->save();

            $dispatch = app('dispatch_service');
            $dispatch->updateUser([
                'user_id' => $this->id,
                'email' => $newEmail,
            ]);

            $service = app('user_panel');
            $service->updateUserInfo($this->id, $newEmail);
        });
    }

    /**
     * @throws \Throwable
     */
    public function changeMobile($newMobile, $mobileCountryCode)
    {
        \DB::transaction(function () use ($newMobile, $mobileCountryCode) {
            $this->mobile = $newMobile;
            $this->mobile_country_code = $mobileCountryCode;
            $this->save();

            $dispatch = app('dispatch_service');
            $dispatch->updateUser([
                'user_id' => $this->id,
                'mobile' => $newMobile,
                'mobile_country_code' => $mobileCountryCode,
            ]);
        });
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.users.full-access',
            $currentWarehouse
        );
    }

    /**
     * read all the disabled user to cache
     * @return null
     */
    public static function disableUsersToCache()
    {
        $users_id = User::where('state', 'disabled')->get()->pluck('id');
        Helper::writeLog('disabled_users', $users_id);
        Cache::forever('disabled_users_id', $users_id);
    }

    /**
     * check if a user is disabled
     */
    public static function isDisabledUser($user_id)
    {
        $users_id = Cache::get('disabled_users_id');
        if (!$users_id) {
            self::disableUsersToCache();
            $users_id = Cache::get('disabled_users_id');
        }
        return $users_id->contains($user_id);
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        self::created(function ($model) {
            $panel = app('user_panel');
            $panel->pushUser($model);
        });

        self::updated(function ($model) {
            // update disabled users cache
            self::disableUsersToCache();
        });

        User::observe(UserDisableObserver::class);
    }
}
