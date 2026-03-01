<?php

namespace App;

use App\Helper;
use App\Interfaces\RoleUserContract;
use App\Models\Acl\WarehouseUser;
use App\Observers\UserDisableObserver;
use App\Services\External\WeChatService;
use App\Services\Global\RequestCache;
use App\Services\Internal\Sender\SenderService;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Traits\RoleUser;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\App;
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
 * @property string $vendors_review_state
 * @property int|null $discounts_submitter_id
 * @property int|null $vendors_submitter_id
 * @property string|\Carbon\Carbon|null $discounts_submit_at
 * @property string|\Carbon\Carbon|null $vendors_submit_at
 * @property int|null $discounts_reviewer_id
 * @property int|null $vendors_reviewer_id
 * @property string|\Carbon\Carbon|null $discounts_review_at
 * @property string|\Carbon\Carbon|null $vendors_review_at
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
 * @property array $erp_names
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
 * @property-read int|null $bulk_outbound_orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Commodity[] $commodities
 * @property-read int|null $commodities_count
 * @property-read mixed $name_to_string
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
 * @property \Illuminate\Support\Carbon|null $deleted_at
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
    public const ERP_JSTERP = 'JSTERP';// 聚水潭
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
    public const ERP_WDT = 'WDT';//旺店通
    public const ERP_NATUREHIKE = 'NATUREHIKE';
    public const ERP_JIJIA = 'jijiaERP';
    public const ERP_LINGXING_WMS = 'LINGXING_WMS';//node LINGXING_WMS 这个和 LINGXING 视为两个独立的ERP 没有关系
    public const ERP_SELLFOX = 'SELLFOX';// 赛狐
    public const ERP_MIAOSHOW = 'Miaoshou';// 妙手
    public const ERP_JACKYUN = 'JACKYUN';// 吉客云
    public const ERP_HTYWMS = 'HTYWMS';// 海豚云
    public const ERP_DATACACIQUES = 'DataCaciques';// 数字酋长

    public const ERP_STCTERP = 'STCT-Erp';// 街猫ERP
    public const ERP_HORIZONMATRIX_US_ERP = 'HorizonMatrix_US_ERP';

    public const REVIEW_STATE_IN_REVIEW = 'in_review';
    public const REVIEW_STATE_REVIEWED = 'reviewed';

    /**
     * v3对外接口-可使用的已对接的 ERP列表
     *
     * 数据来源：根据 2025-07-08 已在生产中使用的 ERP 列表
     *
     * @return string[]
     */
    public static function v3SupportERP(): array
    {
        return [
            self::ERP_DIANXIAOMI,
            self::ERP_YICANG,
            self::ERP_MABANG,
            self::ERP_LINGXING,
            self::ERP_SELLFOX,
            self::ERP_SHOPELF,
            self::ERP_TONGTU,
            self::ERP_JHERP,
            self::ERP_LINGXING_WMS,
            self::ERP_SOGOODSELLER,
            self::ERP_ODOO,
            self::ERP_JSTERP,
            self::ERP_JACKYUN,
            self::ERP_WDT,
            self::ERP_YARBO, // LINGXING_WMS 和 LINGXING 是两个独立的 ERP
            self::ERP_NETSUITE,
            self::ERP_HTYWMS,
            self::ERP_JIJIA,
            self::ERP_DATACACIQUES,// 数字酋长
            self::ERP_STCTERP,// 街猫ERP
            self::ERP_MIAOSHOW,// 妙手
            self::ERP_HORIZONMATRIX_US_ERP,
        ];
    }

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
        'erp_names'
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
        'erp_names' => 'array'
    ];

    protected $appends = ['name_to_string'];

    public static function getFilters()
    {
        return [
            [
                'type' => 'text',
                'name' => 'userId',
                'label' => Helper::trans('user.get-filters.customer-id'),
            ],
            [
                'type' => 'text',
                'name' => 'username',
                'label' => 'username',
            ],
            [
                'type' => 'text',
                'name' => 'phone',
                'label' => Helper::trans('user.get-filters.phone'),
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
            self::filterDate(Helper::trans('user.get-filters.register-time'))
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

    public function profits()
    {
        return $this->hasMany(DeprecatedUserManagerProfit::class);
    }

    public function commodities()
    {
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
        \App\Helper::deprecatedLog('User::supportERP');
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

        if (App::environment('develop')) {
            $erpNames[] = 'Other';
        }

        return array_merge($erpNames, $users);
    }

    public static function isERPSupported($name)
    {
        \App\Helper::deprecatedLog('User::isERPSupported');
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
        $user = User::find($userId);
        if ($erpName == 'Other' && App::environment() == 'develop') {// develop 环境 Other 默认通过
            return true;
        }
        if (!$user || !$user->erp_names || !is_array($user->erp_names)) {
            return false;
        }
        return in_array($erpName, $user->erp_names, true);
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

    public function statements()
    {
        return $this->hasMany(DeprecatedUserStatement::class);
    }

    public function discounts()
    {
        return $this->hasOne(UserDiscount::class);
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [
            /** @psalm-suppress UndefinedThisPropertyFetch */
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


    public function updateDiscount($submitterId)
    {
        $this->discounts_review_state = self::REVIEW_STATE_IN_REVIEW;
        $this->discounts_submitter_id = $submitterId;
        $this->discounts_submit_at = Carbon::now();
        $this->save();
    }

    public function reviewDiscount($reviewerId)
    {
        $this->discounts_review_state = self::REVIEW_STATE_REVIEWED;
        $this->discounts_reviewer_id = $reviewerId;
        $this->discounts_review_at = Carbon::now();
        $this->save();
    }

    public function updateVendor($submitterId)
    {
        $this->vendors_review_state = self::REVIEW_STATE_IN_REVIEW;
        $this->vendors_submitter_id = $submitterId;
        $this->vendors_submit_at = Carbon::now();
        $this->save();
    }

    public function reviewVendor($reviewerId)
    {
        $this->vendors_review_state = self::REVIEW_STATE_REVIEWED;
        $this->vendors_reviewer_id = $reviewerId;
        $this->vendors_review_at = Carbon::now();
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
        $result = $panel->charge($this, $amount, $currency, $isOnline, $orderId, $remark, $meta);

        try {
            $wxUser = WxUser::where('user_id', $this->id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();
                $params = [
                    'first' => ['value' => Helper::trans('home.online-charge.search.payment-success')],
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
        return $result;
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
                Helper::trans('user-reward-message'),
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
            Helper::trans('user-email-verify-message'),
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

    /**
     * 客户现过的仓库
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function handleWarehouses()
    {
        return $this->hasMany(
            WarehouseUser::class,
            'user_id',
        );
    }
}
