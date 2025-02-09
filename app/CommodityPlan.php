<?php

namespace App;

use App\Exceptions\LogicException as ExceptionsLogicException;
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
        'from_SKU',
        'from_barCode',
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

    // 重写 toArray 方法，手动触发访问器
    public function toArray()
    {
        $attributes = parent::toArray();

        // 手动触发访问器
        $attributes['from_SKU'] = $this->from_SKU;
        $attributes['from_barCode'] = $this->from_barCode;

        if (CommodityPlan::STATE_PROCESSED == $this->state && CommodityPlan::PLAN_TYPE_MODIFY == $this->plan_type) {
            $attributes['from_commodity'] = $this->toCommodity;
            $attributes['to_commodity'] = $this->fromCommodity;
        }

        return $attributes;
    }
}
