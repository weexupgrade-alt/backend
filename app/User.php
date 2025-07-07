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


    public const REVIEW_STATE_IN_REVIEW = 'in_review';
    public const REVIEW_STATE_REVIEWED = 'reviewed';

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
        switch (App::environment()) {
            case 'testing':
            case "local":// 本地环境默认通过
                return match ($userId) {
                    80000 => in_array($erpName, [
                        'Other',
                        'Other1',
                        User::ERP_DIANXIAOMI,
                        User::ERP_YICANG,
                        User::ERP_MABANG,
                        User::ERP_SHOPELF,
                        User::ERP_SELLFOX,
                        User::ERP_TONGTU,
                        User::ERP_JHERP,
                        User::ERP_LINGXING_WMS,
                        User::ERP_SOGOODSELLER,
                        User::ERP_YARBO,
                        User::ERP_LINGXING,
                        User::ERP_NETSUITE,
                    ], true),
                    default => false,
                };
            case "develop": // staging 环境
                if ($erpName == 'Other') {
                    return true;
                }
                return match ($userId) {
                    80000 => in_array($erpName, [
                        'Other',
                        'Other1',
                        User::ERP_DIANXIAOMI,
                        User::ERP_YICANG,
                        User::ERP_MABANG,
                        User::ERP_SHOPELF,
                        User::ERP_SELLFOX,
                        User::ERP_JACKYUN,
                    ], true),// 用于单元测试
                    81130 => $erpName === User::ERP_JHERP,
                    81200 => $erpName === User::ERP_MABANG,
                    81202 => $erpName === User::ERP_DIANXIAOMI,
                    81053 => $erpName === User::ERP_YICANG,
                    81203 => $erpName === User::ERP_SHOPELF,
                    81205 => $erpName === User::ERP_LINGXING_WMS,
                    81206 => $erpName === User::ERP_TONGTU,
                    81204 => $erpName === User::ERP_SELLFOX,
                    81209 => $erpName === User::ERP_MIAOSHOW,
                    81208 => $erpName === User::ERP_JSTERP,
                    81148 => $erpName === User::ERP_SOGOODSELLER,
                    81212 => $erpName === User::ERP_ODOO,
                    81172 => $erpName === User::ERP_WDT,
                    81215 => $erpName === User::ERP_JACKYUN,
                    default => false,
                };
            case "grey":
            case "production":// 灰度环境｜生产环境
                // 每个 userId 可允许的 erpName 列表
                $userErpMap = [
                    80000 => [
                        'Other', 'Other1',
                        User::ERP_DIANXIAOMI,
                        User::ERP_YICANG,
                        User::ERP_MABANG,
                        User::ERP_SHOPELF,
                        User::ERP_SELLFOX,
                    ],
                    82670 => [User::ERP_MABANG],
                    83193 => [User::ERP_MABANG],
                    82490 => [User::ERP_MABANG],
                    80050 => [User::ERP_MABANG],
                    82818 => [User::ERP_MABANG],
                    82247 => [User::ERP_MABANG],
                    82978 => [User::ERP_MABANG, User::ERP_LINGXING],
                    83058 => [User::ERP_MABANG],
                    83228 => [User::ERP_MABANG, User::ERP_LINGXING],
                    83284 => [User::ERP_MABANG],
                    83444 => [User::ERP_MABANG],
                    82405 => [User::ERP_MABANG],
                    83076 => [User::ERP_MABANG],
                    82981 => [User::ERP_MABANG],
                    83013 => [User::ERP_MABANG],
                    83622 => [User::ERP_MABANG, User::ERP_LINGXING],
                    83692 => [User::ERP_MABANG],
                    83575 => [User::ERP_MABANG],
                    81197 => [User::ERP_YICANG],
                    83424 => [User::ERP_YICANG],
                    83422 => [User::ERP_YICANG],
                    83406 => [User::ERP_YICANG],
                    83621 => [User::ERP_YICANG],
                    83566 => [User::ERP_YICANG],
                    83682 => [User::ERP_YICANG],
                    83369 => [User::ERP_YICANG],
                    83229 => [User::ERP_YICANG],
                    82428 => [User::ERP_YICANG],
                    82866 => [User::ERP_YICANG],
                    83578 => [User::ERP_YICANG, User::ERP_DIANXIAOMI],
                    // 店小秘 （2025-05-12）
                    82705 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83514 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83147 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    81505 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83177 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83191 => [User::ERP_DIANXIAOMI, User::ERP_WDT, User::ERP_LINGXING],
                    83461 => [User::ERP_LINGXING],
                    83304 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82368 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    81028 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83523 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    81476 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82946 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83192 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83085 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83356 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83163 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83384 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83084 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83296 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82924 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83442 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83246 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82967 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82870 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83350 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82601 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82911 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83153 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83047 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83375 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83525 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83183 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82872 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82236 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83140 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82227 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    81716 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83200 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83158 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82968 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83298 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82121 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83365 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83370 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82285 => [User::ERP_DIANXIAOMI, User::ERP_ODOO, User::ERP_LINGXING],
                    83235 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82945 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83269 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83219 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    82914 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83146 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83232 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83033 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83215 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING, User::ERP_WDT],
                    83165 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    81615 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83174 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83441 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83237 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    84152 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83618 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83740 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83773 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83587 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83717 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83733 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    84358 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83276 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    84404 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    83782 => [User::ERP_DIANXIAOMI, User::ERP_LINGXING],
                    84166 => [User::ERP_DIANXIAOMI],
                    83633 => [User::ERP_DIANXIAOMI],
                    84414 => [User::ERP_DIANXIAOMI],
                    84353 => [User::ERP_DIANXIAOMI],
                    83754 => [User::ERP_DIANXIAOMI],
                    83712 => [User::ERP_DIANXIAOMI],
                    83534 => [User::ERP_DIANXIAOMI],
                    83518 => [User::ERP_DIANXIAOMI],
                    83614 => [User::ERP_DIANXIAOMI],
                    83732 => [User::ERP_DIANXIAOMI],
                    82922 => [User::ERP_DIANXIAOMI],
                    83636 => [User::ERP_DIANXIAOMI],
                    83673 => [User::ERP_DIANXIAOMI],
                    83598 => [User::ERP_DIANXIAOMI],
                    // ERP_LINGXING
                    82607 => [User::ERP_LINGXING],
                    82597 => [User::ERP_LINGXING],
                    83388 => [User::ERP_LINGXING],
                    83227 => [User::ERP_LINGXING],
                    83154 => [User::ERP_LINGXING],
                    83034 => [User::ERP_LINGXING],
                    83995 => [User::ERP_LINGXING],
                    83596 => [User::ERP_LINGXING],
                    83668 => [User::ERP_LINGXING],
                    83658 => [User::ERP_LINGXING, User::ERP_DIANXIAOMI],
                    82780 => [User::ERP_LINGXING],
                    83549 => [User::ERP_LINGXING],
                    83693 => [User::ERP_LINGXING],
                    83557 => [User::ERP_LINGXING],
                    84310 => [User::ERP_LINGXING],
                    84232 => [User::ERP_LINGXING],
                    83478 => [User::ERP_LINGXING],
                    83652 => [User::ERP_LINGXING],
                    82982 => [User::ERP_LINGXING],
                    83573 => [User::ERP_LINGXING],
                    83681 => [User::ERP_LINGXING],
                    83564 => [User::ERP_LINGXING],
                    83226 => [User::ERP_LINGXING],
                    83635 => [User::ERP_LINGXING],
                    83431 => [User::ERP_LINGXING],
                    82735 => [User::ERP_LINGXING],
                    82277 => [User::ERP_LINGXING],
                    83470 => [User::ERP_LINGXING],
                    83766 => [User::ERP_LINGXING],
                    83247 => [User::ERP_LINGXING],
                    82294 => [User::ERP_LINGXING],
                    83642 => [User::ERP_LINGXING],
                    83281 => [User::ERP_LINGXING],
                    83508 => [User::ERP_LINGXING],
                    // ERP_SELLFOX
                    83648 => [User::ERP_SELLFOX],
                    83593 => [User::ERP_SELLFOX],
                    83483 => [User::ERP_SELLFOX],
                    83143 => [User::ERP_SELLFOX],
                    83340 => [User::ERP_SELLFOX],
                    // ShopElf 网店精灵
                    82299 => [User::ERP_SHOPELF],
                    // ERP_ODOO
                    81212 => [User::ERP_ODOO],
                    // 通途 TTool
                    83346 => [User::ERP_TONGTU],
                    82199 => [User::ERP_TONGTU],
                    82436 => [User::ERP_TONGTU],
                    83645 => [User::ERP_TONGTU],
                    // 鲸荟 ERP_JHERP
                    83538 => [User::ERP_JHERP],
                    83410 => [User::ERP_JHERP],
                    81904 => [User::ERP_JHERP, User::ERP_SOGOODSELLER],//Sogoodseller ERP_SOGOODSELLER
                    82848 => [User::ERP_JHERP],
                    82124 => [User::ERP_JHERP],
                    82229 => [User::ERP_JHERP],
                    83109 => [User::ERP_JHERP],
                    83434 => [User::ERP_JHERP],
                    83199 => [User::ERP_JHERP],
                    82612 => [User::ERP_JHERP, User::ERP_LINGXING],
                    83248 => [User::ERP_JHERP],
                    83056 => [User::ERP_JHERP],
                    83471 => [User::ERP_JHERP],
                    // 领星 WMS
                    81672 => [User::ERP_LINGXING_WMS, User::ERP_LINGXING],
                    83533 => [User::ERP_LINGXING_WMS],
                    // 聚水潭 JSTERP
                    83156 => [User::ERP_JSTERP],
                    83279 => [User::ERP_JSTERP],
                    83742 => [User::ERP_JSTERP],
                    // 吉客云 ERP_JACKYUN
                    83689 => [User::ERP_JACKYUN, User::ERP_LINGXING],
                    84278 => [User::ERP_JACKYUN],
                    83589 => [User::ERP_JACKYUN],
                    83779 => [User::ERP_JACKYUN],
                    // 旺店通 ERP_WDT
                    83116 => [User::ERP_WDT],
                    83236 => [User::ERP_WDT],
                    83196 => [User::ERP_WDT],
                    83360 => [User::ERP_WDT],
                    81764 => [User::ERP_WDT],
                    83537 => [User::ERP_WDT],
                    // yarbo
                    82949 => [User::ERP_YARBO],
                    // ERP_NETSUITE
                    84418 => [User::ERP_NETSUITE],
                ];

                return isset($userErpMap[$userId]) && in_array($erpName, $userErpMap[$userId], true);
            default:
                return false;
        }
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
        $panel->charge($this, $amount, $currency, $isOnline, $orderId, $remark, $meta);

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
