<?php

namespace App;

use App\Exceptions\LogicException;
use App\Helper;
use App\BankAccount;
use App\Services\Business\Payment\PaymentService;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ChargeOrder
 *
 * @property string $pay_state
 * @property User $user
 * @property int $id
 * @property int $user_id
 * @property string $payment
 * @property string|null $paid_at
 * @property string $amount
 * @property string $currency
 * @property string $payment_id
 * @property array|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $charge_order_id 系统生成唯一充值标识ID
 * @property string|null $charge_at 发起充值时间
 * @property string|null $sub_payment_name 支付平台对应支付子产品名称
 * @property string|float|null $req_payment_amount 提交给支付平台的充值金额，方便对账
 * @property string|float $service_fee_rate 服务费费率
 * @property string|float $service_fee_amount 服务费金额
 * @property string|float $actual_deposit_amount 服务费金额
 * @property string|float $current_exchange_rate 入账金额到支付金额转换汇率
 * @property string|null $payment_amount_currency 充值支付金额提交给支付平台对应币种（汇聚为人民币）
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property string|null $statement_id 流水编号
 * @property string $charge_type 充值类型，online线上充值，offline线下充值
 * @property string|null $remittance_date 汇款日期，线下充值时使用
 * @property string|null $remittance_channel 汇款渠道，线下充值时使用
 * @property string|null $remittance_currency 汇款币种，线下充值时使用
 * @property string|null $remittance_amount_credited 汇款实到金额，线下充值时使用
 * @property string|null $payer_name 付款人姓名，线下充值时使用
 * @property string|null $payment_voucher 付款凭证，线下充值时使用
 * @property string|null $bank_transaction_no 银行交易流水号，线下充值时使用
 * @property int|null $creator_id 创建者ID，线下充值时使用
 * @property string|null $creator_type 创建者类型
 * @property string|null $user_visible 用户是否可见
 * @property int|null $reviewer_id 审核人ID，线下充值时使用
 * @property string|null $review_time 审核时间，线下充值时使用
 * @property string|null $review_comment 审核备注，线下充值时使用
 * @property string|null $review_image 审核图片，线下充值时使用
 * @property-read \App\AdminUser|null $reviewer
 * @property-read \App\ChargeInvoice|null $invoice
 * @property-read \App\BankAccount|null $bank
 * @property-read string $show_state
 */
class ChargeOrder extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $casts = [
        'meta' => 'array',
        'remittance_date' => 'date',
        'review_time' => 'datetime',
    ];

    protected $fillable = [
        'pay_state',
        'amount',
        'req_payment_amount',
        'currency',
        'exchange_rate',
        'payment',
        'user_id',
        'payment_id',
        'meta',
        'charge_order_id',
        'charge_at',
        'sub_payment_name',
        'service_fee_rate',
        'service_fee_amount',
        'actual_deposit_amount',
        'current_exchange_rate',
        'payment_amount_currency',
        'charge_type',
        'remittance_date',
        'remittance_channel',
        'remittance_currency',
        'payer_name',
        'payment_voucher',
        'bank_transaction_no',
        'reviewer_id',
        'review_time',
        'review_comment',
        'review_image',
        'statement_id',
        'creator_id',
        'creator_type',
        'user_visible'
    ];

    protected $appends = [
        'actions',
        'account',
        'remittance_amount',
        'deposit_amount',
        'service_fee',
        'show_state',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pay($remark = null, $isOnline = true)
    {
        $amount = $this->actual_deposit_amount;
        if ($amount <= 0) {
            throw new LogicException(Helper::trans('charge-order.pay.amount-less-than-zero'));
        }
        if ($amount > $this->amount) {
            throw new LogicException(Helper::trans('charge-order.pay.amount-greater-than-deposit'));
        }
        $result = $this->user->addBalance(
            $amount,
            $remark ?: $this->payment,
            $this->currency,
            $isOnline,
            null,
            null,
        );
        $this->statement_id = $result['statement']['statement_id'];
        $this->save();
    }

    public function getExchangeRate()
    {
        $currency = $this->currency;

        if (in_array($currency, Warehouse::getCurrencyList())) {
            return 1;
        }

        return $currency;
    }

    /**
     * 服务费费率。paypal为5%，其它为0
     * @return float|int
     */
    public function getServiceFeeRate()
    {
        //paypal为5%
        if ($this->payment == PaymentService::PAYPAY_NAME) {
            return 0.05;
        }
        return 0;
    }

    /**
     * @param float $amount 入账金额
     * @param float $serviceFeeRate 服务费费率。paypal为5%，其它为0
     * @return float
     */
    public function getServiceFeeAmount($amount, $serviceFeeRate)
    {
        return Helper::roundUp($amount * $serviceFeeRate, 2);
    }

    /**
     * 实际入账金额，为提交到用户面板的真实入账金额。=amount - amount * service_fee_rate
     * @param float $amount 入账金额
     * @param float $serviceFeeRate 服务费费率。paypal为5%，其它为0
     */
    public function getActualDepositAmount($amount, $serviceFeeRate)
    {
        return bcsub($amount, $this->getServiceFeeAmount($amount, $serviceFeeRate), 2);
    }

    // Charge type constants
    public const CHARGE_TYPE_ONLINE = 'online';
    public const CHARGE_TYPE_OFFLINE = 'offline';

    // 线上充值
    public const STATUS_UNPAID = 'unpaid'; // 未支付
    public const STATUS_FAILED = 'paid_failed'; // 审核通过
    // 线下充值
    public const STATUS_DRAFT = 'draft'; // 草稿;
    public const STATUS_PENDING = 'pending';
    public const STATUS_REJECTED = 'rejected'; // 审核失败
    // 公共状态
    public const STATUS_PAID = 'paid'; // 已充值
    // 已删除
    public const SHOW_STATE_DELETED = 'deleted';

    /**
     * Get the invoice for this charge order.
     */
    public function invoice()
    {
        return $this->hasOne(ChargeInvoice::class);
    }

    /**
     * Get the reviewer that reviewed this charge order.
     */
    public function reviewer()
    {
        return $this->belongsTo(AdminUser::class, 'reviewer_id');
    }

    /**
     * Check if charge order is online type.
     */
    public function isOnline()
    {
        return $this->charge_type === self::CHARGE_TYPE_ONLINE;
    }

    /**
     * Check if charge order is offline type.
     */
    public function isOffline()
    {
        return $this->charge_type === self::CHARGE_TYPE_OFFLINE;
    }

    /**
     * Check if charge order is pending.
     */
    public function isPending()
    {
        return $this->pay_state === self::STATUS_PENDING;
    }

    /**
     * Check if charge order is rejected.
     */
    public function isRejected()
    {
        return $this->pay_state === self::STATUS_REJECTED;
    }

    /**
     * Check if charge order is completed.
     */
    public function isPaid()
    {
        return $this->pay_state === self::STATUS_PAID;
    }

    public static function getChargeOrderId(int $userId)
    {
        $today = date('ymd');
        $namespace = 'joinpay' . $userId . $today;
        $padLength = Incrementer::padLength(4);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);
        return static::orderIdPrefix() . $userId . $today .  $id;
    }


    protected static function orderIdPrefix()
    {
        return 'RE';
    }

    /**
     * Scope for online charge orders.
     */
    public function scopeOnline($query)
    {
        return $query->where('charge_type', self::CHARGE_TYPE_ONLINE);
    }

    /**
     * Scope for offline charge orders.
     */
    public function scopeOffline($query)
    {
        return $query->where('charge_type', self::CHARGE_TYPE_OFFLINE);
    }

    /**
     * Scope for pending charge orders.
     */
    public function scopePending($query)
    {
        return $query->where('pay_state', self::STATUS_PENDING);
    }

    public function getShowStateAttribute()
    {
        $showState = $this->pay_state;
        if (!empty($this->deleted_at)) {
            // 已删除
            return self::SHOW_STATE_DELETED;
        }
        return $showState;
    }

    public function getActionsAttribute()
    {
        // view 查看
        // resubmit 重新提交
        // apply-invoice 申请开票
        // approve 审核通过
        // reject 审核拒绝
        // invoice-approve 同意开票
        // invoice-reject 拒绝开票

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            return $this->getAdminActions();
        } else {
            return $this->getUserActions();
        }
    }

    protected function getUserActions()
    {
        $actions = ['view'];

        if ($this->deleted_at) {
            return $actions;
        }

        if ($this->pay_state === static::STATUS_DRAFT && $this->creator_id == Auth::id()) {
            $actions = array_merge($actions, ['edit', 'confirm', 'delete']);
        }

        if ($this->pay_state === static::STATUS_PENDING && $this->creator_id == Auth::id()) {
            $actions = array_merge($actions, ['revert']);
        }

        // 线下充值审核不通过，支持重新提交
        if ($this->isOffline() && $this->isRejected()) {
            $actions[] = 'resubmit';
        }

        // 已充值状态可以申请开票
        if ($this->isPaid() && ($this->invoice === null || $this->invoice->invoice_status === 'rejected')) {
            $actions[] = 'apply-invoice';
        }

        return $actions;
    }

    protected function getAdminActions()
    {
        $actions = ['view'];

        if ($this->deleted_at) {
            return $actions;
        }

        if ($this->pay_state === static::STATUS_DRAFT && $this->creator_id == Auth::id()) {
            $actions = array_merge($actions, ['edit', 'confirm', 'delete']);
        }

        if ($this->pay_state === static::STATUS_PENDING && $this->creator_id == Auth::id()) {
            $actions = array_merge($actions, ['revert']);
        }

        // 离线充值待审核状态，管理员可以审核
        if ($this->isOffline() && $this->isPending()) {
            $actions = array_merge($actions, ['approve', 'reject']);
        }

        // 开票中状态，财务可以处理开票
        if ($this->invoice && $this->invoice->invoice_status === 'pending') {
            $actions = array_merge($actions, ['invoice-approve', 'invoice-reject']);
        }

        return $actions;
    }

    public function getPaymentVoucherAttribute($voucher)
    {
        return Helper::ossUrl($voucher);
    }

    public function setPaymentVoucherAttribute($voucher): void
    {
        $this->attributes['payment_voucher'] = Helper::ossPath($voucher);
    }

    public function getReviewImageAttribute($image)
    {
        return Helper::ossUrl($image);
    }

    public function setReviewImageAttribute($image): void
    {
        $this->attributes['review_image'] = Helper::ossPath($image);
    }

    /**
     * 判断发票类型是否可用
     */
    public function canApplyInvoiceType($invoiceType)
    {
        $acceptTypes = [
            'vat' => [
                'CNY'
            ],
            'invoice' => [
                'USD',
                'CAD'
            ]
        ];
        if (!isset($acceptTypes[$invoiceType])) {
            return false;
        }

        if ($this->charge_type === 'offline') {
            $currency = $this->remittance_currency;
        } else {
            $currency = $this->payment_amount_currency ?: $this->currency;
        }
        return in_array($currency, $acceptTypes[$invoiceType]);
    }

    public function humanState()
    {
        switch ($this->show_state) {
            case static::STATUS_DRAFT:
                return Helper::trans('charge-orders.human-state.draft');
            case static::STATUS_UNPAID:
                return Helper::trans('charge-orders.human-state.unpaid');
            case static::STATUS_FAILED:
                return Helper::trans('charge-orders.human-state.paid_failed');
            case static::STATUS_PAID:
                return Helper::trans('charge-orders.human-state.paid');
            case static::STATUS_PENDING:
                return Helper::trans('charge-orders.human-state.pending');
            case static::STATUS_REJECTED:
                return Helper::trans('charge-orders.human-state.rejected');
            case static::SHOW_STATE_DELETED:
                return Helper::trans('charge-orders.human-state.deleted');
        }

        return '-';
    }

    public function humanChargeType()
    {
        switch ($this->charge_type) {
            case static::CHARGE_TYPE_ONLINE:
                return Helper::trans('charge-orders.human-charge-type.online');
            case static::CHARGE_TYPE_OFFLINE:
                return Helper::trans('charge-orders.human-charge-type.offline');
        }

        return '-';
    }

    /**
     * 收款渠道
     */
    public function bank()
    {
        return $this->hasOne(BankAccount::class, 'channel_name', 'remittance_channel');
    }

    /**
     * 收款账户
     */
    public function getAccountAttribute()
    {
        if ($this->bank) {
            return json_decode($this->bank->account_info, true)['account'] ?? '';
        }
        return '';
    }

    public function creator()
    {
        // 根据 creator_type 动态关联
        return $this->morphTo();
    }

    public function getRemittanceAmountAttribute()
    {
        if ($this->charge_type == self::CHARGE_TYPE_OFFLINE) {
            return "{$this->amount}({$this->remittance_currency})";
        } else {
            if ($this->payment_amount_currency) {
                return "{$this->req_payment_amount}({$this->payment_amount_currency})";
            }
            return "{$this->amount}({$this->currency})";
        }
    }

    public function getDepositAmountAttribute()
    {
        return "{$this->actual_deposit_amount}({$this->currency})";
    }

    public function getServiceFeeAttribute()
    {
        if ($this->charge_type == self::CHARGE_TYPE_OFFLINE) {
            return "{$this->service_fee_amount}({$this->remittance_currency})";
        } else {
            if ($this->payment_amount_currency) {
                return "{$this->service_fee_amount}({$this->payment_amount_currency})";
            }
            return "{$this->service_fee_amount}({$this->currency})";
        }
    }
}
