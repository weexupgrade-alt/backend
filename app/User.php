<?php

namespace App;

use App\Exceptions\UserStatementException;
use App\Interfaces\RoleUserContract;
use App\Services\WeChatService;
use App\Traits\RoleUser;
use Carbon\Carbon;
use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Overtrue\Pinyin\Pinyin;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\User
 *
 * @property int $id
 * @property string $username
 * @property string $email
 * @property string $password
 * @property float $credit
 * @property string|null $company
 * @property string $state
 * @property string|null $phone
 * @property float $balance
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
 * @property \App\UserDiscount $discounts
 * @property array|null $in_review_discounts
 * @property string $discounts_review_state
 * @property int|null $discounts_submitter_id
 * @property string|null $discounts_submit_at
 * @property int|null $discounts_reviewer_id
 * @property string|null $discounts_review_at
 * @property string|null $api_token
 * @property string $company_id
 * @property bool $can_use_bulk_service
 * @property bool $confirmed_bulk_clause
 * @property bool $can_use_direct_order
 * @property bool $can_use_return_plan
 * @property int|null $admin_user_id
 * @property bool $can_claim
 * @property int|null $second_level_admin_id
 * @property float|null $balance_lower_than
 * @property string|null $aws_access_key_id
 * @property string|null $aws_secret_access_key
 * @property string|null $merchant_id
 * @property int $email_verify
 * @property string|null $email_verify_token
 * @property bool $shipping_insurance
 * @property int $recommend_user_id
 * @property int $recommend_reward_status
 * @property bool $support_tickets
 * @property string|null $mabang_access_token
 * @property string|null $mabang_account_id
 * @property int $default_warehouse
 * @property bool $can_use_check_repair
 * @property int $mobile_country_code
 * @property string|null $state_comment
 * @property-read \App\AdminUser|null $admin_user
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkCommodity[] $bulkCommodities
 * @property-read int|null $bulk_commodities_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrder[] $bulkOutboundOrders
 * @property-read int|null $bulk_outbound_orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Commodity[] $commodities
 * @property-read int|null $commodities_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseHandleItem[] $handleItems
 * @property-read int|null $handle_items_count
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrder[] $outboundOrders
 * @property-read int|null $outbound_orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ProfitRecord[] $profitRecords
 * @property-read int|null $profit_records_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\UserManagerProfit[] $profits
 * @property-read int|null $profits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\UserStatement[] $statements
 * @property-read int|null $statements_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntry[] $warehouseEntries
 * @property-read int|null $warehouse_entries_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User canAssignUser($admin_id)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereAdminUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereApiToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereAwsAccessKeyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereAwsSecretAccessKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereBalance($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereBalanceLowerThan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCanClaim($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCanUseBulkService($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCanUseCheckRepair($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCanUseDirectOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCanUseReturnPlan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCertificateImage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCertificateNo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCertified($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCompany($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCompanyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereConfirmedBulkClause($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereConfirmedClause($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereCredit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereDefaultWarehouse($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereDiscounts($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereDiscountsReviewAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereDiscountsReviewState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereDiscountsReviewerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereDiscountsSubmitAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereDiscountsSubmitterId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereEmailVerify($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereEmailVerifyToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereInReviewDiscounts($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereMabangAccessToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereMabangAccountId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereMerchantId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereMobile($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereMobileCountryCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereRecommendRewardStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereRecommendUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereSecondLevelAdminId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereShippingInsurance($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereStateComment($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereSupportTickets($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereUserType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\User whereUsername($value)
 * @mixin \Eloquent
 */
class User extends Authenticatable implements RoleUserContract, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use Notifiable, RoleUser;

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
        'mabang_access_token',
        'mabang_account_id',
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

    /**
     * 将名称转为英文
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

    /**
     * 企业主账号 拥有所有权限
     * @return bool
     */
    public function isSuperAdmin()
    {
        return true;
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
    public function deduceBalanceQuietly(
        $amount,
        $remark,
        $orderId = null,
        $meta = null
    ) {
        return $this->deduceBalance($amount, $remark, $orderId, $meta, true);
    }

    //扣减余额 生成流水记录
    public function deduceBalance(
        $amount,
        $remark,
        $orderId = null,
        $meta = null,
        $noThrow = false
    ) {
        return \DB::transaction(function () use (
            $amount,
            $remark,
            $orderId,
            $meta,
            $noThrow
        ) {
            $beforeAmount = $this->balance;
            $afterAmount = $this->balance - $amount;

            if (!$this->hasEnoughAmount($amount)) {
                MessageHelper::createInsufficientBalanceDelivery(
                    $this->id,
                    $beforeAmount,
                    $orderId,
                    $amount
                );
                if ($noThrow) {
                    return false;
                }
                throw new UserStatementException(
                    "客户余额和信用额度不足，无法扣减余额，客户余额为：{$beforeAmount} ，信用额度：{$this->credit}，尝试扣款金额：{$amount}，扣费原因：{$remark} "
                );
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
        $beforeAmount = $this->balance;
        $afterAmount = $this->balance + $amount;

        $this->balance = $afterAmount;
        $this->save();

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

        try {
            $wxUser = WxUser::where('user_id', $this->id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();
                $params = [
                    "first" => ["value" => '支付成功'],
                    'keyword1' => '',
                    "keyword2" => ["value" => $amount],
                    "keyword3" => [
                        "value" => Carbon::now()->toDateTimeString(),
                    ],
                ];

                $templateId = config('weixin.template.pay_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::custom_logs('send_error', "rp:" . $exception->getMessage());
        }
    }

    public function payUserBills($bills)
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
            $statement->remark = $bill->remark . "。欠费账单编号：" . $bill->id;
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
        return app('message_server')->getUnreadMessageCount($this->id)['data'];
    }

    public function unreadMessages($limit)
    {
        return app('message_server')->getUnreadMessage(
            $this->id,
            'main',
            1,
            $limit
        )['data'];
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
            "admin.users.full-access",
            $currentWarehouse
        );
    }

    public function hasWarehouseDataAccess()
    {
        return true;
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
    }
}
