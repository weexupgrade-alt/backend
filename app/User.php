<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Observers\UserDisableObserver;
use App\Services\RequestCache;
use App\Services\Sender\SenderService;
use App\Services\UserPanel\UserPanelService;
use App\Services\WeChatService;
use App\Traits\RoleUser;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Overtrue\Pinyin\Pinyin;
use OwenIt\Auditing\Contracts\Auditable;
use Tymon\JWTAuth\Contracts\JWTSubject;

/**
 * App\User
 *
 * @property int $id
 * @property string $username
 * @property string $email
 * @property string $password
 * @property string $credit
 * @property string|null $company
 * @property string $state
 * @property string|null $phone
 * @property string $balance
 * @property string|null $address
 * @property string|null $mobile
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $user_type
 * @property string|null $name
 * @property string|null $certificate_no
 * @property string|null $certificate_image
 * @property bool $certified
 * @property bool $confirmed_clause
 * @property \App\UserDiscount|null|array $discounts
 * @property array|null $in_review_discounts
 * @property string $discounts_review_state
 * @property int|null $discounts_submitter_id
 * @property string|null $discounts_submit_at
 * @property int|null $discounts_reviewer_id
 * @property string|null $discounts_review_at
 * @property string|null $api_token
 * @property bool $can_use_bulk_service
 * @property bool $confirmed_bulk_clause
 * @property bool $can_use_direct_order
 * @property bool $can_use_return_plan
 * @property int|null $admin_user_id
 * @property bool $can_claim
 * @property int|null $second_level_admin_id
 * @property string|null $balance_lower_than
 * @property string|null $aws_access_key_id
 * @property string|null $aws_secret_access_key
 * @property string|null $merchant_id
 * @property int $email_verify
 * @property string|null $email_verify_token
 * @property bool $shipping_insurance
 * @property int $recommend_user_id
 * @property int $recommend_reward_status
 * @property bool $support_tickets
 * @property string|null $erp_access_token
 * @property string|null $erp_account_id
 * @property int $default_warehouse
 * @property bool $can_use_check_repair
 * @property int $mobile_country_code
 * @property string|null $state_comment
 * @property string|null $erp_name
 * @property string|null $last_logged_at
 * @property null $role
 * @property bool $can_use_truck_service
 * @property mixed $wallets
 * @property-read \App\AdminUser|null $adminUser
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Commodity[] $bulkCommodities
 * @property-read int|null $bulk_commodities_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrder[] $bulkOutboundOrders
 * @property-read int|null $bulk_outbound_orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Commodity[] $commodities
 * @property-read int|null $commodities_count
 * @property-read mixed $name_to_string
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\DataScopePermission[] $handleItems
 * @property-read int|null $handle_items_count
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrder[] $outboundOrders
 * @property-read int|null $outbound_orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ProfitRecord[] $profitRecords
 * @property-read int|null $profit_records_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\DeprecatedUserManagerProfit[] $profits
 * @property-read int|null $profits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\DeprecatedUserStatement[] $statements
 * @property-read int|null $statements_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\InboundOrder[] $warehouseEntries
 * @property-read int|null $warehouse_entries_count
 * @method static \Illuminate\Database\Eloquent\Builder|User canAssignUser($admin_id)
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAdminUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereApiToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAwsAccessKeyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAwsSecretAccessKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereBalance($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereBalanceLowerThan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCanClaim($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCanUseBulkService($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCanUseCheckRepair($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCanUseDirectOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCanUseReturnPlan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCanUseTruckService($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCertificateImage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCertificateNo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCertified($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCompany($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereConfirmedBulkClause($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereConfirmedClause($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCredit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereDefaultWarehouse($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereDiscounts($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereDiscountsReviewAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereDiscountsReviewState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereDiscountsReviewerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereDiscountsSubmitAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereDiscountsSubmitterId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmailVerify($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmailVerifyToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereErpAccessToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereErpAccountId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereErpName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereInReviewDiscounts($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereLastLoggedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereMerchantId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereMobile($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereMobileCountryCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRecommendRewardStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRecommendUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereSecondLevelAdminId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereShippingInsurance($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereStateComment($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereSupportTickets($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUserType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUsername($value)
 * @method static \Illuminate\Notifications\RoutesNotifications|User notify($value)
 * @mixin \Eloquent
 */
class User extends AuthenticatableUser implements RoleUserContract, Auditable, JWTSubject
{
    use \OwenIt\Auditing\Auditable;
    use Notifiable;
    use RoleUser;
    use SoftDeletes;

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
    public const ERP_ODOO = 'ODOO';// 字母「欧」不是「零」
    public const ERP_YARBO = 'yarbo';
    public const ERP_WDT = 'WDT';
    public const ERP_NATUREHIKE = 'NATUREHIKE';
    public const ERP_JIJIA = 'jijiaERP';

    protected $userFromUserpanel;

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
        'support_tickets',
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

    public static function getFilters()
    {
        return [
            [
                'type' => 'text',
                'name' => 'userId',
                'label' => '客户ID',
            ],
            [
                'type' => 'text',
                'name' => 'username',
                'label' => 'username',
            ],
            [
                'type' => 'text',
                'name' => 'phone',
                'label' => '联系电话',
                'validations' => [
                    'isTelNumber' => true
                ]
            ],
            [
                'type' => 'select',
                'label' => 'state',
                'name' => 'state',
                'options' => 'enums.user.state',
            ],
            self::currencyFilter(),
            self::filterDate('注册时间')
        ];
    }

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

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     * @deprecated 未查到有调用
     */
    public function bulkOutboundOrders()
    {
        \App\Helper::deprecatedLog('User::bulkOutboundOrders');
        return $this->hasMany(BulkOutboundOrder::class)->where(
            'warehouse_id',
            $this->default_warehouse
        );
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     * @deprecated 未查到有调用
     */
    public function warehouseEntries()
    {
        \App\Helper::deprecatedLog('User::warehouseEntries');
        return $this->hasMany(InboundOrder::class)->where(
            'warehouse_id',
            $this->default_warehouse
        );
    }

    public function handleItems()
    {
        return $this->morphMany(DataScopePermission::class, 'handleable');
    }

    public function profits()
    {
        return $this->hasMany(DeprecatedUserManagerProfit::class);
    }

    public function commodities()
    {
        return $this->hasMany(Commodity::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     * @deprecated 未查到有调用
     */
    public function bulkCommodities()
    {
        \App\Helper::deprecatedLog('User::bulkCommodities');
        return $this->hasMany(Commodity::class);
    }

    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class);
    }

    public function getUserFromPanel()
    {
        if (!$this->userFromUserpanel) {
            $panel = app('user_panel');
            $this->userFromUserpanel = $panel->getUser($this->id);
        }
        return $this->userFromUserpanel;
    }

    /**
     * 根据币种信息去用户面板拿取用户信息
     * @param $currency
     */
    public function getUserForPanelForCurrency($currency)
    {
        $panel = app('user_panel');
        return $panel->getUser($this->id, $currency);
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
            static::ERP_ODOO,
            static::ERP_YARBO,
            static::ERP_WDT,
            static::ERP_NATUREHIKE,
            static::ERP_JIJIA,
        ];

        // 用户自建ERP
        $users = [
            // 2024-11-02 以下用户已全部禁用
            // 82115,
            // 81712,
            // 82141,
            // 81848,
            // 81999,
            // 82085,

            83444,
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

    /**
     * 判断 V3 接口客户 ID 是否支持指定的 ERP 名称
     *
     * @param int $userId
     * @param string $erpName
     * @return bool
     */
    public static function isUserERP(int $userId, string $erpName): bool
    {
        return match ($userId) {
            80000 => in_array($erpName, [
                'Other',
                'Other1',
                User::ERP_DIANXIAOMI
            ], true),
            default => false,
        };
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

    /**
     * @return string
     * @deprecated 未查到有调用
     */
    public function discountReviewState()
    {
        \App\Helper::deprecatedLog('User::discountReviewState');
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
        return $this->hasMany(DeprecatedUserStatement::class);
    }

    public function discounts()
    {
        return $this->hasOne(UserDiscount::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     * @deprecated 未查到有调用
     */
    public function profitRecords()
    {
        \App\Helper::deprecatedLog('User::profitRecords');
        return $this->hasMany(ProfitRecord::class);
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

    public function hasPermission($permission, $currentWarehouse = null)
    {
        return true;
    }



    public function getDiscount($warehouseId, $discountType, $name, $productType, $mode, $path = null)
    {
        $service = app('user_panel');
        return $service->getOneDiscount($this->id, $warehouseId, $discountType, $name, $productType, $mode, $path);
    }

    /**
     * @param $warehouseId
     * @param $name
     * @param $productType
     * @param $mode
     * @param $path
     * @return mixed
     * 一个快捷函数，用于获取小包储位折扣
     * @deprecated 未查到有调用
     */
    public function getStorageDiscount($warehouseId)
    {
        \App\Helper::deprecatedLog('User::getStorageDiscount');
        $service = app('user_panel');
        return $service->getDiscount(
            $this->id,
            $warehouseId,
            UserPanelService::DISCOUNT_TYPE_DEFAULT,
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_CARGO
        );
    }

    /**
     * @param $warehouseId
     * @param $name
     * @param $productType
     * @param $mode
     * @param $path
     * @return mixed
     * 一个快捷函数，用于获取大宗非转运储位折扣
     */
    public function getBulkStorageDiscount($warehouseId)
    {
        $service = app('user_panel');
        return $service->getDiscount(
            $this->id,
            $warehouseId,
            UserPanelService::DISCOUNT_TYPE_DEFAULT,
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_CARGO
        );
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
        return isset($user['status']) && $user['status'] == 'limited';
    }

    //扣减余额 生成流水记录
    public function deduceBalance($warehouseId, $mode, $chargeDetails, $amount, $remark, $currency, $orderId = null, $tracking = null, $meta = null, $forceCost = false)
    {
        $panel = app('user_panel');
        $panel->pay($this, $warehouseId, $mode, $chargeDetails, $amount, $currency, $orderId, $tracking, $remark, $meta, $forceCost);
    }

    //增加余额 生成流水记录
    public function addBalance($amount, $remark, $currency, $isOnline = true, $orderId = null, $meta = null)
    {
        $panel = app('user_panel');
        $panel->charge($this, $amount, $currency, $isOnline, $orderId, $remark, $meta);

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

    /**
     * @return int
     * @deprecated 未查到有调用
     */
    public function unreadMessageCount()
    {
        \App\Helper::deprecatedLog('User::unreadMessageCount');

        $unreadMessageCount = Message::query()
            // @phpstan-ignore-next-line
            ->where('recipient_id', \Auth::user()->id)
            ->where('status', Message::STATUS_UNREAD)
            ->count();
        return min($unreadMessageCount, 99);
    }


    public function messageIdentification()
    {
        return $this->id;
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
        return DeprecatedUserStatement::where('user_id', $this->id)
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
                Warehouse::CURRENCY_USD,
                false
            );
            $this->recommend_reward_status = 1;
            $this->save();

            MessageHelper::sendRewardNotice($user->id);
        }
    }

    public function sendEmailVerification()
    {
        $url = config('app.frontend_url') . "/external/verify-email?code={$this->email_verify_token}";
        $sender = app(SenderService::class);
        return $sender->email(
            $this->email,
            'register',
            $this->username,
            'zipto邮箱校验',
            [
                'username' => $this->username,
                'url' => $url
            ]
        );
    }

    /**
     * @param $newEmail
     * @param bool $verified 是否一同设置为已通过邮箱验证
     * @throws \Throwable
     */
    public function changeEmail($newEmail, $verified = true)
    {
        Helper::deprecatedLog('User::changeEmail');
        \DB::transaction(function () use ($newEmail, $verified) {
            $this->email = $newEmail;
            $verified && $this->email_verify = 1;
            $this->save();

            $service = app('user_panel');
            $service->updateUserInfo($this->id, $newEmail);
        });
    }

    /**
     * @throws \Throwable
     */
    public function changeMobile($newMobile, $mobileCountryCode)
    {
        Helper::deprecatedLog('User::changeMobile');
        \DB::transaction(function () use ($newMobile, $mobileCountryCode) {
            $this->mobile = $newMobile;
            $this->mobile_country_code = $mobileCountryCode;
            $this->save();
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
     * check if a user is disabled
     */
    public static function isDisabledUser($user_id)
    {
        // 先看当前请求是否缓存有
        $status = app(RequestCache::class)->getUserStatus($user_id);
        if ($status) {
            return $status == 'disabled';
        }

        $user = User::find($user_id);
        if (!$user) {
            return false;
        }
        $userFromPanel = $user->getUserFromPanel();
        // 保存到全局数组中，这样下次就不用再去请求了
        if (isset($userFromPanel['status'])) {
            app(RequestCache::class)->setUserStatus($user_id, $userFromPanel['status']);
        }
        return (isset($userFromPanel['status']) && $userFromPanel['status'] == 'disabled');
    }


    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        self::created(function ($model) {
            $panel = app('user_panel');
            $panel->pushUser($model);
        });

        User::observe(UserDisableObserver::class);
    }

    /**
     * 获取用户默认仓库对应的币种
     * @return string
     */
    public function getDefaultWarehouseCurrency()
    {
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->findOrFail($this->default_warehouse);

        return $warehouse->currency;
    }

    /**
     * 获得默认仓库
     * 如果是子账号，应当获取子账号的默认仓库
     * 否则就是主用户的默认仓库 #2444
     */
    public function getDefaultWarehouseAttribute()
    {
        if (\Auth::guard('web')->user() && $emplyeeToken = \Auth::guard('web')->getPayload()['employee_token']) {
            $employeeUser = \Auth::guard('user_employee')->setToken($emplyeeToken)->user();
            return $employeeUser->default_warehouse;
        } else {
            return $this->attributes['default_warehouse'];
        }
    }

    /**
     * @desc 获取 certificate_image 时候 去掉前缀
     * @param $certificateImage
     * @return string|null
     */
    public function getCertificateImageAttribute($certificateImage): ?string
    {
        if (empty($certificateImage)) {
            return $certificateImage;
        }
        // 这里特殊处理一下 保持原样返回不加 oss 路径，之前就是不加的
        return ltrim($certificateImage, '/');
    }

    /**
     * @desc 设置 certificate_image 时候 转换为 oss 相对路径
     * @param $certificateImage
     * @return void
     */
    public function setCertificateImageAttribute($certificateImage): void
    {
        $this->attributes['certificate_image'] = Helper::ossPath($certificateImage);
    }
}
