<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\Incrementer;
use App\AdminUser;
use Carbon\Carbon;
use App\Helper;

/**
 * 财务交易模型
 *
 * @property int $id 主键ID
 * @property string $transactionId 业务编号
 * @property string $type 业务类型 (refund|surcharge|virtual_recharge)
 * @property string|null $refund_type 返款类型 (statement_refund|special_refund)
 * @property string $state 状态 (draft|pending_review|finished|rejected)
 * @property string|null $statementId 流水编号
 * @property string|null $remark 备注
 * @property int $admin_id 管理员ID
 * @property int $user_id 用户ID
 * @property string $currency 币种 (USD|CAD|CNY|EUR|GBP)
 * @property float $amount 总金额
 * @property string|null $review_state 审核状态 (approve|reject)
 * @property array|null $reviewer_roles 允许审核的角色
 * @property array|null $reviewer_users 允许审核的用户列表
 * @property int|null $review_admin_id 实际审核人ID
 * @property string|null $review_reason 审核原因
 * @property \Carbon\Carbon|null $reviewed_at 审核时间
 * @property \Carbon\Carbon|null $charged_at 扣款时间(虚拟充值)
 * @property array|null $statements 流水列表(返款)
 * @property array|null $charge_items 费用明目(额外扣费)
 * @property array|null $attachments 附件
 * @property array|null $images 图片
 * @property array|null $attributes 扩展属性
 * @property \Carbon\Carbon $created_at 创建时间
 * @property \Carbon\Carbon $updated_at 更新时间
 * @property \Carbon\Carbon|null $deleted_at 删除时间
 *
 * @property-read array $actions 可执行的操作列表
 * @property-read string $show_state 前端展示状态
 * @property-read \App\AdminUser|null $reviewer 审核人关联
 *
 * @method static \Illuminate\Database\Eloquent\Builder|FinancialTransaction withTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|FinancialTransaction onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|FinancialTransaction withoutTrashed()
 */
class FinancialTransaction extends Model implements Auditable
{
    use AuditableTrait;
    use HasFactory;
    use SoftDeletes;
    use StateMachine;
    use HasSnowflakePrimary;

    protected $fillable = ['type', 'user_id', 'currency', 'amount', 'remark', 'charge_items', 'refund_type', 'statements', 'attributes', 'images', 'charged_at','admin_id'];

    protected $casts = [
        'charge_items' => 'json',
        'statements' => 'json',
        'attributes' => 'json',
        'images' => 'json',
        'reviewer_roles' => 'json',
        'reviewer_users' => 'json'
    ];

    public const STATE_DRAFT = 'draft'; // 草稿
    public const STATE_PENDING_REVIEW = 'pending_review'; // 等待审核
    public const STATE_FINISHED = 'finished'; // 操作成功
    public const STATE_REJECTED = 'rejected'; // 审核不通过
    public const SHOW_STATE_DELETED = 'deleted'; // 已删除

    public const TYPE_REFUND = 'refund'; // 返款
    public const TYPE_SURCHARGE = 'surcharge'; // 额外扣费
    public const TYPE_VIRTUAL_RECHARGE = 'virtual_recharge'; // 虚拟充值

    public const REFUND_TYPE_STATEMENT = 'statement_refund'; // 流水返款
    public const REFUND_TYPE_SPECIAL = 'special_refund'; // 特殊返款

    public const REVIEW_STATE_APPROVE = 'approve';
    public const REVIEW_STATE_REJECT = 'reject';

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->transactionId = self::calcTransactionId($model->user_id);
            $model->updateReviewer();
        });
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT, //草稿
            static::STATE_PENDING_REVIEW, //等待审核
            static::STATE_FINISHED, //完成
            static::STATE_REJECTED, //审核不通过
        ];

        $defaultState = static::STATE_DRAFT;

        $events = [
            [
                'name' => 'confirm', //确认扣费
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_FINISHED,
                'before' => function () {
                    $this->doSurcharge();
                }
            ],
            [
                'name' => 'submit', // 提交审核
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_PENDING_REVIEW,
                'before' => function () {
                }
            ],
            [
                'name' => 'approve', // 通过审核
                'from' => static::STATE_PENDING_REVIEW,
                'to' => static::STATE_FINISHED,
                'before' => function () {
                    if ($this->type == self::TYPE_REFUND) {
                        $this->doRefund();
                    } elseif ($this->type == self::TYPE_VIRTUAL_RECHARGE) {
                        $this->doVirtualRecharge();
                    }
                }
            ],
            [
                'name' => 'reject', // 驳回审核
                'from' => static::STATE_PENDING_REVIEW,
                'to' => static::STATE_REJECTED,
                'before' => function () {
                }
            ],
            [
                'name' => 'revert', // 撤回
                'from' => static::STATE_PENDING_REVIEW,
                'to' => static::STATE_DRAFT,
                'before' => function () {
                }
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function getActionsAttribute()
    {
        // view 查看
        // edit 修改
        // confirm 确认
        // submit 提交审核
        // delete 删除
        // approve 审核通过
        // reject 驳回
        // revert 撤回
        $actions = ['view'];

        if ($this->isState(static::STATE_DRAFT)) {
            $actions = array_merge($actions, ['edit', 'delete']);

            if ($this->type == self::TYPE_SURCHARGE) {
                $actions = array_merge($actions, ['confirm']);
            } else {
                $actions = array_merge($actions, ['submit']);
            }
        }

        if ($this->isState(static::STATE_PENDING_REVIEW)) {
            $actions = array_merge($actions, ['revert']);
            if ($this->canReview()) {
                $actions = array_merge($actions, ['approve', 'reject']);
            }
        }

        if ($this->canDuplicate()) {
            $actions = array_merge($actions, ['duplicate']);
        }

        return $actions;
    }

        /**
     * 对前端返回可展示的状态
     */
    public function getShowStateAttribute()
    {
        $showState = $this->state;
        if (!empty($this->deleted_at)) {
            return self::SHOW_STATE_DELETED;
        }
        return $showState;
    }

    public static function getRefundTypes()
    {
        return [
            self::REFUND_TYPE_STATEMENT,
            self::REFUND_TYPE_SPECIAL,
        ];
    }

    public static function getTypes()
    {
        return [
            self::TYPE_REFUND,
            self::TYPE_SURCHARGE,
            self::TYPE_VIRTUAL_RECHARGE
        ];
    }

    public static function calcTransactionId($user_id)
    {
        $today = date('ymd');
        $namespace = 'financial_transaction' . $user_id . $today;

        $padLength = Incrementer::padLength(4);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);

        return static::getTransactionIdPrefix() . $user_id . $today . $id;
    }

    /**
     * 获取财务交易的前缀， 都将使用 F 开头
     * @return string
     */
    public static function getTransactionIdPrefix()
    {
        return 'F';
    }

    public static function getReviewers()
    {
        return config('financial')['reviewers'];
    }

    public function updateReviewer()
    {
        $config = config('financial');
        $type = $this->type;
        $amount = $this->amount;
        $reviewerRule = $config['review_rule'][$type] ?? null;
        $this->reviewer_roles = null;
        $this->reviewer_users = null;
        if (!$reviewerRule) {
            return null; // 没有配置审核规则
        }
        $amount = $this->amount;
        foreach ($reviewerRule as $rule) {
            if ($amount > $rule['amount']['gt'] && $amount <= $rule['amount']['lte']) {
                if ($rule['type'] == 'role') {
                    $roles = $this->reviewer_roles;
                    $roles[] = $rule['role_id'];
                    $this->reviewer_roles = $roles;
                } else {
                    $users = $this->reviewer_users;
                    $users[] = $rule['user_id'];
                    $this->reviewer_users = $users;
                }
            }
        }
    }

    public function canUpdate()
    {
        return $this->state === self::STATE_DRAFT;
    }

    public function canDuplicate()
    {
        return $this->state === self::STATE_REJECTED;
    }

    public function canConfirm()
    {
        return $this->state === self::STATE_DRAFT && $this->type === self::TYPE_SURCHARGE;
    }

    public function canSubmit()
    {
        return $this->state === self::STATE_DRAFT && in_array($this->type, [self::TYPE_REFUND, self::TYPE_VIRTUAL_RECHARGE]);
    }

    public function canDelete()
    {
        return $this->state === self::STATE_DRAFT && !$this->trashed();
    }

    public function canReview()
    {
        // 检查是否有审核权限
        if ($this->reviewer_roles || $this->reviewer_users) {
            $admin = auth('admin')->user();
            if (!$admin) {
                return false;
            }

            $reviewerRoles = $this->reviewer_roles ?: [];
            $reviewerUsers = $this->reviewer_users ?: [];

            if (in_array($admin->role_id, $reviewerRoles) || in_array($admin->id, $reviewerUsers)) {
                return true;
            }
        }
        return false;
    }

    public function reviewer()
    {
        return $this->hasOne(AdminUser::class, 'id', 'review_admin_id');
    }

    /**
     * @desc 获取图片地址时候自动转换为oss绝对路径
     * @param $value
     * @return array
     */
    public function getImagesAttribute($value): array
    {
        if (is_null($value) || !json_decode($value)) {
            return [];
        }

        return array_filter(array_map(function ($item) {
            return $item && !is_array($item) ? Helper::ossUrl($item) : null;
        }, json_decode($value, true)));
    }

    /**
     * @desc 获取文件地址时候自动转换为 oss 绝对路径
     * @param $value
     * @return array
     */
    public function getAttributesAttribute($value): array
    {
        if (is_null($value) || !json_decode($value)) {
            return [];
        }

        return array_filter(array_map(function ($item) {
            return $item && !is_array($item) ? Helper::ossUrl($item) : null;
        }, json_decode($value, true)));
    }

    public function doSurcharge()
    {
        $details = [];
        foreach ($this->charge_items as $item) {
            $details[] = array(
                'name' => $item['key'],
                'plan_amount' => $item['amount'],
                'identifier_type' => 'SURCHARGE',
                'identifier' => $this->id,
                "charged_at" => Carbon::now("UTC"),
                "mode" => "once",
            );
        }
        // 调用扣费接口
        $result = app('user_panel')->surcharge($this->id, $this->user_id, $details, $this->amount, $this->currency, $this->remark, ['eng_message' => 'Surcharge :' . $this->remark]);
        if ($result && isset($result['statement_id'])) {
            // 保存流水号
            $this->statementId = $result['statement_id'];
            $this->save();
        }
    }

    public function doRefund()
    {
        // 调用扣费接口
        $result = app('user_panel')->refund($this->id, $this->user_id, $this->refund_type, $this->statements, $this->amount, $this->currency, $this->remark, ['eng_message' => 'Refund :' . $this->remark]);
        if ($result && isset($result['statement_id'])) {
            // 保存流水号
            $this->statementId = $result['statement_id'];
            $this->save();
        }
    }

    public function doVirtualRecharge()
    {
        // 调用扣费接口
        $result = app('user_panel')->virtualRecharge($this->id, $this->user_id, $this->charged_at, $this->amount, $this->currency, $this->remark, ['eng_message' => 'Virtual Recharge :' . $this->remark]);
        if ($result && isset($result['statement_id'])) {
            // 保存流水号
            $this->statementId = $result['statement_id'];
            $this->save();
        }
    }
}
