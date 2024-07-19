<?php

namespace App;

use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

class CommodityPlan extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $table = 'commodity_plans';

    protected $fillable = [
        'plan_type',
        'user_id',
        'from_commodity_id',
        'to_commodity_id',
        'state',
    ];

    /**
     * 表单验证字段中文对照表
     * @var string[]
     */
    public static $validationAttributes = [
        'id'                => '产品处理计划',
        'fromCommodityIds'  => '来源产品',
        'planType'          => '计划类型',
        'toCommodity'       => '目标产品',
    ];

    public const STATE_DRAFT = 'draft'; // 草稿
    public const STATE_PROCESSING = 'processing'; // 处理中
    public const STATE_WAITING_FOR_BUSINESS_END = 'waiting_for_business_end'; // 等待业务完成
    public const STATE_PROCESSED = 'processed'; // 已处理
    public const STATE_DELETED = 'deleted'; // 已删除

    public const PLAN_TYPE_PRESERVE = 'preserve'; // 保留
    public const PLAN_TYPE_DELETE = 'delete'; // 删除
    public const PLAN_TYPE_MODIFY = 'modify'; // 修改
    public const PLAN_TYPE_MERGE = 'merge'; // 合并

    public static $planTypesMap = [
        self::PLAN_TYPE_PRESERVE,
        self::PLAN_TYPE_DELETE,
        self::PLAN_TYPE_MODIFY,
        self::PLAN_TYPE_MERGE,
    ];

    /**
     * user
     * @return BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * fromCommodity
     * @return HasOne
     */
    public function fromCommodity()
    {
        return $this->hasOne(Commodity::class, 'id', 'from_commodity_id')->withoutGlobalScope(DataTypeScope::class);
    }

    /**
     * toCommodity
     * @return HasOne
     */
    public function toCommodity()
    {
        return $this->hasOne(UniqueCommodity::class, 'id', 'to_commodity_id');
    }

    /**
     * 确认处理计划
     */
    public function confirm()
    {
        // 判断是否有未完成的业务
        // TODO
        $hasProcessinigBusiness = true;

        if (!$hasProcessinigBusiness) { /** @phpstan-ignore-line */
            // 没有未完成的业务开始处理
            $this->state = self::STATE_PROCESSING;
            $this->save();

            // 分发异步任务进行处理
            // TODO
        } else {
            // 有完成的任务状态变为等待业务完成
            $this->state = self::STATE_WAITING_FOR_BUSINESS_END;
            $this->save();
        }
    }

    /**
     * 作废处理计划
     */
    public function cancel()
    {
        DB::transaction(function () {
            $this->state = self::STATE_DELETED;
            $this->save();

            // 删除唯一产品表的记录
            if ($this->toCommodity) {
                $this->toCommodity->delete();
            }

            $this->delete();
        });
    }
}
