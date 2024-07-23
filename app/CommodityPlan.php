<?php

namespace App;

use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use LogicException;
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
        return $this->hasOne(Commodity::class, 'id', 'from_commodity_id')->withoutGlobalScope(DataTypeScope::class)->withTrashed();
    }

    /**
     * toCommodity
     * @return HasOne
     */
    public function toCommodity()
    {
        return $this->hasOne(UniqueCommodity::class, 'id', 'to_commodity_id')->withTrashed();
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

    public function runMerge()
    {
        if (self::STATE_PROCESSING != $this->state) {
            throw  new LogicException('计划为「' . $this->state . '」状态不支持执行合并');
        }

        switch ($this->plan_type) {
            case self::PLAN_TYPE_DELETE:
                // 软删来源商品和目标商品
                DB::transaction(function () {
                    $this->fromCommodity->delete();
                    $this->toCommodity->delete();
                    $this->state = self::STATE_PROCESSED;
                    $this->save();
                });
                break;
            case self::PLAN_TYPE_MODIFY:
                DB::transaction(function () {
                    $fromCommodity = $this->fromCommodity;
                    $fromCommodityId = $fromCommodity->id;
                    $toCommodity = $this->toCommodity;
                    $toCommodityId = $toCommodity->id;

                    // 来源商品插入到「唯一商品」表
                    $uniqueFromCommodity = new UniqueCommodity($fromCommodity->toArray());

                    // 「唯一商品表」的目标商品 id 更新为来源商品 id
                    $toCommodity->id = $fromCommodityId;
                    $toCommodity->save();

                    // 「唯一商品表」的来源商品 id 更新为目标商品 id
                    $uniqueFromCommodity->id = $toCommodityId;
                    $uniqueFromCommodity->save();
                    $uniqueFromCommodity->delete();

                    // 目标商品插入到「v2_commodities」表
                    $commodity = null;
                    if ('bulk_commodity' == $fromCommodity->data_type) {
                        $commodity = new BulkCommodity($toCommodity->toArray());
                        $commodity->data_type = 'bulk_commodity';
                    } elseif ('commodity' == $fromCommodity->data_type) {
                        $commodity = new Commodity($toCommodity->toArray());
                        $commodity->data_type = 'commodity';
                    }

                    // 「v2_commodities」表的来源商品 id 更新为目标商品 id
                    $fromCommodity->id = $toCommodityId;
                    $fromCommodity->save();
                    $fromCommodity->delete();

                    // 「v2_commodities」表的目标商品 id 更新为来源商品 id
                    $commodity->id = $fromCommodityId;
                    $commodity->save();

                    // 更新计划为已处理
                    $this->state = self::STATE_PROCESSED;
                    $this->save();
                });
                break;
            case self::PLAN_TYPE_MERGE:
                // 查询相同 to_commodity_id 的计划，如果 from_commodity_id 为一个大宗、一个小包则为大宗小包「一对一合并」，否则为「一对多」
                $commodityPlans = CommodityPlan::query()
                    ->where('to_commodity_id', $this->to_commodity_id)
                    ->get();

                // 统计来源商品的类型
                $bulkCommodityCount = 0;
                $commodityCount = 0;
                foreach ($commodityPlans as $commodityPlan) {
                    if ('bulk_commodity' == $commodityPlan->fromCommodity->data_type) {
                        $bulkCommodityCount++;
                    } elseif ('commodity' == $commodityPlan->fromCommodity->data_type) {
                        $commodityCount++;
                    }
                }

                // 大宗小包一对一合并
                if (1 == $bulkCommodityCount && 1 == $commodityCount) {
                    // 循环处理产品计划
                    /** @var CommodityPlan $commodityPlanToProcess */
                    foreach ($commodityPlans as $commodityPlanToProcess) {
                        $fromCommodity = $commodityPlanToProcess->fromCommodity;
                        $fromCommodityId = $fromCommodity->id;
                        $toCommodity = $commodityPlanToProcess->toCommodity;

                        // 往「v2_commodities」创建一个大宗商品
                        $commodity = null;
                        if ('bulk_commodity' == $fromCommodity->data_type) {
                            $commodity = new BulkCommodity($toCommodity->toArray());
                            $commodity->data_type = 'bulk_commodity';
                        } elseif ('commodity' == $fromCommodity->data_type) {
                            // 往「v2_commodities」创建一个小包商品
                            $commodity = new Commodity($toCommodity->toArray());
                            $commodity->data_type = 'commodity';
                        }

                        // 「v2_commodities」表的来源商品 id 更新为目标商品 id
                        $fromCommodity->id = $commodity->id;
                        $fromCommodity->save();
                        $fromCommodity->delete();

                        // 「v2_commodities」表的目标商品 id 更新为来源商品 id
                        $commodity->id = $fromCommodityId;
                        $commodity->save();

                        // 更新计划为已处理
                        $commodityPlanToProcess->state = self::STATE_PROCESSED;
                        $commodityPlanToProcess->save();
                    }
                } else {
                    // 大宗小包一对多合并
                    // TODO
                }
                break;
        }
    }
}
