<?php

namespace App;

use App\Exceptions\LogicException as ExceptionsLogicException;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\MergeCommodity;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        $mergeManager = new MergeCommodity($this->id, $this);
        $mergeManager->merge();

        // 计划确认以后，把除了计划中的来源商品以外的其他商品，按照「保留」类型的计划进行处理
        if (self::STATE_DRAFT != $this->refresh()->state) {
            $fromCommodityIds = CommodityPlan::query()
                ->where('to_commodity_id', $this->to_commodity_id)
                ->pluck('from_commodity_id')
                ->toArray();

            $uniqueCommoditiesAfterProcess = Commodity::query()
                ->withoutGlobalScope(DataTypeScope::class)
                ->whereDoesntHave('commodityPlan') // 过滤已经创建计划的商品
                ->where('user_id', $this->user_id)
                ->where('SKU', $this->from_SKU)
                ->whereNotIn('id', $fromCommodityIds)
                ->get();

            // 实际情况应该只有一个，如果还有多个不做处理（采用其他类型继续进行处理）
            if (1 == $uniqueCommoditiesAfterProcess->count()) {
                // 判断 SKU、barCode 在唯一表是否已存在
                if (
                    UniqueCommodity::query()
                        ->where('SKU', $uniqueCommoditiesAfterProcess->first()->SKU)
                        ->exists()
                    || UniqueCommodity::query()
                    ->where('barCode', $uniqueCommoditiesAfterProcess->first()->barCode)
                    ->exists()
                ) {
                    throw  new ExceptionsLogicException(
                        '产品：' . $uniqueCommoditiesAfterProcess->first()->id . ' - ' . $uniqueCommoditiesAfterProcess->first()->SKU . ' - SKU 或 barCode 已存在不能自动创建保留计划',
                        422
                    );
                }

                DB::transaction(function () use ($uniqueCommoditiesAfterProcess) {
                    $uniqueCommodityAfterProcess = $uniqueCommoditiesAfterProcess->first();
                    $uniqueCommodity = UniqueCommodity::create($uniqueCommodityAfterProcess->toArray());
                    // 保留这里应该插入原商品的 id
                    $uniqueCommodity->id = $uniqueCommodityAfterProcess->id;
                    $uniqueCommodity->save();

                    CommodityPlan::create([
                        'plan_type'         => self::PLAN_TYPE_PRESERVE,
                        'state'             => self::STATE_PROCESSED,
                        'user_id'           => $this->user_id,
                        'from_commodity_id' => $uniqueCommodityAfterProcess->id,
                        'to_commodity_id'   => $uniqueCommodity->id,
                        'from_SKU'          => $uniqueCommodityAfterProcess->SKU,
                        'from_barCode'      => $uniqueCommodityAfterProcess->barCode,
                    ]);

                    // 把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
                    $uniqueCommodityAfterProcess->unique_commodity_id = $uniqueCommodity->id;
                    $uniqueCommodityAfterProcess->save();
                });
            }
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

            // 作废时清除掉来源商品的 unique_commodity_id
            $this->fromCommodity->unique_commodity_id = null;
            $this->fromCommodity->save();

            // 删除唯一产品表的记录
            if ($this->toCommodity) {
                // 如果是 delete 类型执行应删除
                if (self::PLAN_TYPE_DELETE == $this->plan_type) {
                    $this->toCommodity->forceDelete();
                } else {
                    $this->toCommodity->delete();
                }
            }

            $this->delete();
        });
    }

    public function runMerge()
    {
//        if (self::STATE_PROCESSING != $this->state) {
//            throw  new LogicException('计划 - ' . $this->id . ' - 为「' . $this->state . '」状态不支持执行合并');
//        }
//
//        // 开始进行合并，关闭相同产品间属性同步修改
//        Commodity::$shouldListenToUpdated = false;
//
//        switch ($this->plan_type) {
//            case self::PLAN_TYPE_DELETE:
//                DB::transaction(function () {
//                    $uniqueCommodity = UniqueCommodity::query()
//                        ->withTrashed()
//                        ->find($this->from_commodity_id);
//
//                    if (!$uniqueCommodity) {
//                        $toCommodityArr = $this->fromCommodity->toArray();
//                        $toCommodityArr['deleted_at'] = now();
//                        $uniqueCommodity = UniqueCommodity::create($toCommodityArr);
//
//                        // 删除这里应该插入原商品的 id
//                        $uniqueCommodity->id = $this->from_commodity_id;
//                        $uniqueCommodity->save();
//                    }
//
//                    // 软删来源商品和目标商品
//                    $this->refresh();
//                    $this->fromCommodity->delete();
//                    $this->toCommodity->delete();
//                    $this->state = self::STATE_PROCESSED;
//                    $this->save();
//                });
//
//                // 合并完成之后，解锁产品id
//                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$this->from_commodity_id]);
//                Cache::forget($key);
//                break;
//            case self::PLAN_TYPE_MODIFY:
//                DB::transaction(function () {
//                    $fromCommodity = $this->fromCommodity;
//                    $fromCommodityId = $fromCommodity->id;
//                    $toCommodity = $this->toCommodity;
//                    $toCommodityId = $toCommodity->id;
//
//                    // 来源商品插入到「唯一商品」表
//                    $fromCommodityArr = $fromCommodity->toArray();
//                    $fromCommodityArr['deleted_at'] = now();
//                    $uniqueFromCommodity = new UniqueCommodity($fromCommodityArr);
//
//                    // 「唯一商品表」的目标商品 id 更新为来源商品 id
//                    $toCommodity->id = $fromCommodityId;
//                    $toCommodity->save();
//
//                    // 「唯一商品表」的来源商品 id 更新为目标商品 id
//                    $uniqueFromCommodity->id = $toCommodityId;
//                    $uniqueFromCommodity->save();
//                    $uniqueFromCommodity->delete();
//
//                    // 目标商品插入到「v2_commodities」表
//                    $commodity = null;
//                    if ('bulk_commodity' == $fromCommodity->data_type) {
//                        $commodity = new BulkCommodity($toCommodity->toArray());
//                        $commodity->data_type = 'bulk_commodity';
//                    } elseif ('commodity' == $fromCommodity->data_type) {
//                        $commodity = new Commodity($toCommodity->toArray());
//                        $commodity->data_type = 'commodity';
//                    }
//
//                    // 「v2_commodities」表的来源商品 id 更新为目标商品 id
//                    $fromCommodity->id = $toCommodityId;
//                    $fromCommodity->save();
//                    $fromCommodity->delete();
//
//                    // 「v2_commodities」表的目标商品 id 更新为来源商品 id
//                    $commodity->id = $fromCommodityId;
//                    $commodity->save();
//
//                    // 更新最终商品的 unique_commodity_id 为自身 id
//                    $commodity->unique_commodity_id = $fromCommodityId;
//                    $commodity->save();
//
//                    // 更新计划为已处理
//                    $this->state = self::STATE_PROCESSED;
//                    $this->save();
//                });
//
//                // 合并完成之后，解锁产品id
//                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$this->from_commodity_id]);
//                Cache::forget($key);
//                break;
//            case self::PLAN_TYPE_MERGE:
//                // 查询相同 to_commodity_id 的计划，如果 from_commodity_id 为一个大宗、一个小包则为大宗小包「一对一合并」，否则为「一对多」
//                $commodityPlans = CommodityPlan::query()
//                    ->where('to_commodity_id', $this->to_commodity_id)
//                    ->get();
//
//                // 统计来源商品的类型
//                $bulkCommodityCount = 0;
//                $commodityCount = 0;
//                foreach ($commodityPlans as $commodityPlan) {
//                    if ('bulk_commodity' == $commodityPlan->fromCommodity->data_type) {
//                        $bulkCommodityCount++;
//                    } elseif ('commodity' == $commodityPlan->fromCommodity->data_type) {
//                        $commodityCount++;
//                    }
//                }
//
//                // 大宗小包一对一合并
//                if (1 == $bulkCommodityCount && 1 == $commodityCount) {
//                    DB::transaction(function () use ($commodityPlans) {
//                        // 循环处理产品计划
//                        /** @var CommodityPlan $commodityPlanToProcess */
//                        foreach ($commodityPlans as $commodityPlanToProcess) {
//                            $commodityPlanToProcess->refresh();
//                            if (self::STATE_PROCESSING != $commodityPlanToProcess->state) {
//                                throw  new LogicException('计划 - ' . $commodityPlanToProcess->id . ' - 为「' . $commodityPlanToProcess->state . '」状态不支持执行合并');
//                            }
//
//                            $fromCommodity = $commodityPlanToProcess->fromCommodity;
//                            $fromCommodityId = $fromCommodity->id;
//                            $toCommodity = $commodityPlanToProcess->toCommodity;
//
//                            // 往「v2_commodities」创建一个大宗商品
//                            $commodity = null;
//                            if ('bulk_commodity' == $fromCommodity->data_type) {
//                                $commodity = new BulkCommodity($toCommodity->toArray());
//                                $commodity->data_type = 'bulk_commodity';
//                            } elseif ('commodity' == $fromCommodity->data_type) {
//                                // 往「v2_commodities」创建一个小包商品
//                                $commodity = new Commodity($toCommodity->toArray());
//                                $commodity->data_type = 'commodity';
//                            }
//
//                            // 「v2_commodities」表的来源商品 id 更新为目标商品 id
//                            $fromCommodity->id = $commodity->id;
//                            $fromCommodity->save();
//                            $fromCommodity->delete();
//
//                            // 「v2_commodities」表的目标商品 id 更新为来源商品 id
//                            $commodity->id = $fromCommodityId;
//                            $commodity->save();
//
//                            // 更新最终商品的 unique_commodity_id 目标商品 id
//                            $commodity->unique_commodity_id = $toCommodity->id;
//                            $commodity->save();
//
//                            // 更新计划为已处理
//                            $commodityPlanToProcess->state = self::STATE_PROCESSED;
//                            $commodityPlanToProcess->save();
//
//                            // 合并完成之后，解锁产品id
//                            $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityPlanToProcess->from_commodity_id]);
//                            Cache::forget($key);
//                        }
//                    });
//                } else {
//                    // 大宗小包一对多合并
//                }
//                break;
//        }
//
//        // 合并结束，开启相同产品间属性同步修改
//        Commodity::$shouldListenToUpdated = true;
    }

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
