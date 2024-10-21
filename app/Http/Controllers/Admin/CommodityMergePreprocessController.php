<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\CommodityMergePreprocessController\BatchConfirmCommodityPlanRequest;
use App\Http\Requests\Admin\CommodityMergePreprocessController\CancelCommodityPlanRequest;
use App\Http\Requests\Admin\CommodityMergePreprocessController\ConfirmCommodityPlanRequest;
use App\Http\Requests\Admin\CommodityMergePreprocessController\StoreCommodityPlanRequest;
use App\Http\Requests\Traits\AdminCommoditiesController\IndexRequest;
use App\PendingCommodity;
use App\Services\CommodityMerge\BaseData;
use App\Services\DataType\Scopes\DataTypeScope;
use App\UniqueCommodity;
use App\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CommodityMergePreprocessController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    public function __construct()
    {
        parent::__construct();

        // 当前用户如果是非超级管理员角色，则提示功能已停用
        if (!AdminUser::isSuperAdmin() && 'GET' != request()->getMethod()) {
            throw new LogicException('该功能已停用', 422);
        }
    }

    /**
     * 待处理的商品列表
     */
    public function pendingCommodities(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $name = $request->input('name');
        $categoryId = $request->input('categoryId');
        $userId = $request->input('userId');

        // 筛选条件说明
        // 1. 相同用户 SKU 重复
        // 2. 没有创建产品处理计划
        // 3. unique_commodity_id 为 null
        // 4. deleted_at 为 null
        // 5. 不同用户 SKU 或 barCode 重复
        $query = PendingCommodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->whereRaw('
                (
                    (user_id, "SKU") IN (
                        SELECT user_id, "SKU"
                        FROM v2_commodities
                        WHERE deleted_at IS NULL
                        GROUP BY user_id, "SKU"
                        HAVING COUNT(*) > 1
                    )
                    OR (user_id, "barCode") IN (
                        SELECT user_id, "barCode"
                        FROM v2_commodities
                        WHERE deleted_at IS NULL
                        GROUP BY user_id, "barCode"
                        HAVING COUNT(*) > 1
                    )
                    OR  "SKU" IN (
                        SELECT "SKU"
                        FROM "v2_commodities" vc1
                        WHERE vc1.deleted_at IS NULL
                        GROUP BY "SKU"
                        HAVING COUNT(DISTINCT vc1.user_id) > 1
                    )
                    OR  "barCode" IN (
                        SELECT "barCode"
                        FROM "v2_commodities" vc2
                        WHERE vc2.deleted_at IS NULL
                        GROUP BY "barCode"
                        HAVING COUNT(DISTINCT vc2.user_id) > 1
                    )
                )
            ')
            ->whereNull('unique_commodity_id')
            ->whereDoesntHave('commodityPlan');

        if ($barCode) {
            $queryBarCode = explode(',', $barCode);

            if (count($queryBarCode) > 1) {
                $query = $query->where(function (Builder $query) use ($queryBarCode) {
                    $query->whereIn('SKU', $queryBarCode)
                        ->orWhereIn('barCode', $queryBarCode);
                });
            } else {
                $qBarCode = array_pop($queryBarCode);
                $query = $query->where(function (Builder $query) use ($qBarCode) {
                    $query->where('SKU', $qBarCode)
                        ->orWhere('barCode', $qBarCode);
                });
            }
        }

        if ($categoryId) {
            $query = $query->where('category_id', $categoryId);
        }

        if ($name) {
            $query = $query->where(function (Builder $query) use ($name) {
                $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
            });
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $commodities = $query->orderBy('SKU')
            ->orderBy('id')
            ->paginate(50);

        return $this->response($commodities);
    }

    /**
     * 合并计划列表
     */
    public function commodityPlans(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $name = $request->input('name');
        $categoryId = $request->input('categoryId');
        $state = $request->input('state');
        $planType = $request->input('planType');
        $userId = $request->input('userId');

        $query = CommodityPlan::query()
            ->with([
                'fromCommodity',
                'toCommodity',
            ]);
        if ($userId) {
            $query = $query->where('user_id', $userId);
        }

        if ($state) {
            $query = $query->where('state', $state);
        }

        if ($planType) {
            $query = $query->where('plan_type', $planType);
        }

        if ($barCode) {
            $queryBarCode = explode(',', $barCode);
            if (count($queryBarCode) > 1) {
                $query = $query->where(function (Builder $query) use ($queryBarCode) {
                    $query->whereIn('from_SKU', $queryBarCode)
                        ->orWhereIn('from_barCode', $queryBarCode)
                        ->orWhereHas('toCommodity', function (Builder $query) use ($queryBarCode) {
                            $query->bySKU($queryBarCode); /** @phpstan-ignore-line */
                        });
                });
            } else {
                $qBarCode = array_pop($queryBarCode);
                $query = $query->where(function (Builder $query) use ($qBarCode) {
                    $query->where('from_SKU', $qBarCode)
                        ->orWhere('from_barCode', $qBarCode)
                        ->orWhereHas('toCommodity', function (Builder $query) use ($qBarCode) {
                            $query->bySKU($qBarCode); /** @phpstan-ignore-line */
                        });
                });
            }
        }

        if ($categoryId) {
            $query = $query->where(function (Builder $query) use ($categoryId) {
                $query->whereHas('fromCommodity', function (Builder $query) use ($categoryId) {
                    $query->where('category_id', $categoryId);
                })
                ->orWhereHas('toCommodity', function (Builder $query) use ($categoryId) {
                    $query->where('declareChineseName', $categoryId);
                });
            });
        }

        if ($name) {
            $query = $query->where(function (Builder $query) use ($name) {
                $query->whereHas('fromCommodity', function (Builder $query) use ($name) {
                    $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
                })
                ->orWhereHas('toCommodity', function (Builder $query) use ($name) {
                    $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
                });
            });
        }

        $commodityPlans = $query->orderBy('id', 'desc')
            ->paginate(50);

        return $this->response($commodityPlans);
    }

    /**
     * 创建处理计划
     */
    public function storeCommodityPlan(StoreCommodityPlanRequest $request)
    {
        $fromCommodities = $request->input('fromCommodities');
        $planType = $request->input('planType');
        $toCommodity = $request->input('toCommodity');
        $userId = $request->input('userId');

        switch ($planType) {
            case CommodityPlan::PLAN_TYPE_DELETE:
                // 删除
                // 软删
                DB::transaction(function () use ($fromCommodities, $planType, $userId) {
                    foreach ($fromCommodities as $fromCommodity) {
                        $commodityPlans[] = CommodityPlan::create([
                            'plan_type'         => $planType,
                            'user_id'           => $userId,
                            'from_commodity_id' => $fromCommodity->id,
                            'to_commodity_id'   => $fromCommodity->id,
                            'from_SKU'   => $fromCommodity->SKU,
                            'from_barCode'   => $fromCommodity->barCode,
                        ]);
                    }
                });
                break;
            case CommodityPlan::PLAN_TYPE_PRESERVE:
            case CommodityPlan::PLAN_TYPE_MODIFY:
                // 保留、修改、
                // 创建唯一产品
                DB::transaction(function () use ($fromCommodities, $planType, $toCommodity, $userId) {
                    $uniqueCommodity = UniqueCommodity::create($toCommodity);
                    $platformSKUs = [];
                    $platformBarCodes = [];

                    foreach ($fromCommodities as $fromCommodity) {
                        CommodityPlan::create([
                            'plan_type'         => $planType,
                            'user_id'           => $userId,
                            'from_commodity_id' => $fromCommodity->id,
                            'to_commodity_id'   => $uniqueCommodity->id,
                            'from_SKU'   => $fromCommodity->SKU,
                            'from_barCode'   => $fromCommodity->barCode,
                        ]);
                        $platformSKUs[] = $fromCommodity->SKU;
                        $platformBarCodes[] = $fromCommodity->barCode;
                    }
                    $uniqueCommodity->platformSKUs = implode(',', $platformSKUs);
                    $uniqueCommodity->platformBarCodes = implode(',', $platformBarCodes);

                    $uniqueCommodity->save();
                });
                break;
            case CommodityPlan::PLAN_TYPE_MERGE:
                // 保留、修改、合并
                // 创建唯一产品
                DB::transaction(function () use ($fromCommodities, $planType, $toCommodity, $userId) {
                    $uniqueCommodity = UniqueCommodity::create($toCommodity);
                    $platformSKUs = [];
                    $platformBarCodes = [];

                    // 按大宗、小包统计来源产品
                    $commodities = [];
                    $bulkCommodities = [];

                    // 统计来源商品和目标商品尺寸、重量
                    $weights = []; // 重量
                    $lengths = []; // 长
                    $widths  = []; // 宽
                    $heights = []; // 高

                    foreach ($fromCommodities as $fromCommodity) {
                        // 统计来源商品类型及库存
                        if ('bulk_commodity' == $fromCommodity->data_type) {
                            $bulkCommodity = BulkCommodity::query()->find($fromCommodity->id);
                            $bulkCommodities[$fromCommodity->id] = [
                                'barCode' => $fromCommodity->barCode,
                                'total_mounted_count' => $bulkCommodity->warehouses()->sum('total_mounted_count'),
                            ];
                        } else {
                            $commodity = Commodity::query()->find($fromCommodity->id);
                            $commodities[$fromCommodity->id] = [
                                'barCode' => $fromCommodity->barCode,
                                'total_mounted_count' => $commodity->warehouses()->sum('total_mounted_count'),
                            ];
                        }

                        CommodityPlan::create([
                            'plan_type'         => $planType,
                            'user_id'           => $userId,
                            'from_commodity_id' => $fromCommodity->id,
                            'to_commodity_id'   => $uniqueCommodity->id,
                            'from_SKU'   => $fromCommodity->SKU,
                            'from_barCode'   => $fromCommodity->barCode,
                        ]);
                        $platformSKUs[] = $fromCommodity->SKU;
                        $platformBarCodes[] = $fromCommodity->barCode;

                        // 统计来源商品尺寸
                        $weights[] = $fromCommodity->weight;
                        $lengths[] = $fromCommodity->length;
                        $widths[]  = $fromCommodity->width;
                        $heights[] = $fromCommodity->height;
                    }
                    $uniqueCommodity->platformSKUs = implode(',', $platformSKUs);
                    $uniqueCommodity->platformBarCodes = implode(',', $platformBarCodes);

                    // 目标商品尺寸
                    $weights[] = $uniqueCommodity->weight;
                    $lengths[] = $uniqueCommodity->length;
                    $widths[]  = $uniqueCommodity->width;
                    $heights[] = $uniqueCommodity->height;

                    // 转换为保留两位小数
                    $weights = array_map(function ($value) {
                        return number_format((float)$value, 2, '.', '');
                    }, $weights);
                    $lengths = array_map(function ($value) {
                        return number_format((float)$value, 2, '.', '');
                    }, $lengths);
                    $widths = array_map(function ($value) {
                        return number_format((float)$value, 2, '.', '');
                    }, $widths);
                    $heights = array_map(function ($value) {
                        return number_format((float)$value, 2, '.', '');
                    }, $weights);

                    // 尺寸、重量去重
                    $weights = array_unique($weights);
                    $lengths = array_unique($lengths);
                    $widths = array_unique($widths);
                    $heights = array_unique($heights);

                    // 去重以后总数为 1 说明是一致的，否则不一致,不一致时需要重新测量
                    if (
                        1 == count($weights)
                        && 1 == count($lengths)
                        && 1 == count($widths)
                        && 1 == count($heights)
                    ) {
                        $uniqueCommodity->need_measure = false;
                    } else {
                        $uniqueCommodity->need_measure = true;
                    }

                    // 判断保留哪个条码
                    if (empty($commodities) && !empty($bulkCommodities)) {
                        // 只有大宗商品，找出大宗商品中 total_mounted_count 最大的商品的 barCode
                        $bulkCommodities = array_values($bulkCommodities);
                        usort($bulkCommodities, function ($a, $b) {
                            return $b['total_mounted_count'] - $a['total_mounted_count'];
                        });
                        $bulkCommodity = $bulkCommodities[0];
                        $uniqueCommodity->barCode = $bulkCommodity['barCode'];
                    } elseif (!empty($commodities)) {
                        // 有小包商品，找出小包商品中 total_mounted_count 最大的商品的 barCode
                        $commodities = array_values($commodities);
                        usort($commodities, function ($a, $b) {
                            return $b['total_mounted_count'] - $a['total_mounted_count'];
                        });
                        $commodity = $commodities[0];
                        $uniqueCommodity->barCode = $commodity['barCode'];
                    }

                    $uniqueCommodity->save();
                });
                break;
        }

        return $this->response([], "操作成功");
    }

    /**
     * 批量确认合并计划
     */
    public function batchConfirmCommodityPlan(BatchConfirmCommodityPlanRequest $request)
    {
        $ids = $request->input('ids');
        $ids = explode(',', $ids);
        // 拿到需要确认的计划
        $commodityPlans = CommodityPlan::query()
            ->whereIn('id', $ids)
            ->get();

        if ($commodityPlans->count() <= 0) {
            throw new LogicException('勾选的合并计划没有找到对应计划， 请刷新页面重新提交');
        }

        $commodityPlans->each(function ($commodityPlan) {
            // 针对每种计划进行一些验证
            if (CommodityPlan::STATE_DRAFT != $commodityPlan->state) {
                throw new LogicException($commodityPlan->from_SKU . ' 不是「草稿」状态不支持确认');
            }

            // 如果是 delete 类型，判断商品是否有库存
            if (CommodityPlan::PLAN_TYPE_DELETE == $commodityPlan->plan_type) {
                $warehouses = Warehouse::getActiveWarehouses();
                $commodity = $commodityPlan->fromCommodity;
                foreach ($warehouses as $warehouse) {
                    $totalMountedCount = $commodity->warehouseMountedCount($warehouse->id);
                    if ($totalMountedCount > 0) {
                        throw new LogicException($commodityPlan->from_SKU . ' - SKU:' . $commodity->SKU . ' - 仓库 ' . $warehouse->code . ' - 库存数为：' . $totalMountedCount . ' - 不支持删除');
                    }
                }

                // 判断是否有未完成的业务
                $modelList = BaseData::getModelList();

                // 同步查询
                $results = BaseData::queryData($modelList, $commodity->id);
                // 清除查询为空的数据
                foreach ($results as $modelName => $result) {
                    if (count($result) == 0) {
                        unset($results[$modelName]);
                    }
                }

                if (!empty($results)) {
                    throw new LogicException($commodityPlan->from_SKU . ' - SKU:' . $commodity->SKU . ' - 存在未完成的业务 - 不支持删除');
                }
            }
        })
            ->groupBy('to_commodity_id')
            ->each(function ($plans) {
                // 开始执行确认
                $plans->first()->confirm();
            });

        return $this->response([], "操作成功");
    }

    /**
     * 确认处理计划
     */
    public function confirmCommodityPlan(ConfirmCommodityPlanRequest $request)
    {
        $commodityPlan = $request->input('commodityPlan');
        $commodityPlan->confirm();

        return $this->response([], "操作成功");
    }

    /**
     * 作废处理计划
     */
    public function cancelCommodityPlan(CancelCommodityPlanRequest $request)
    {
        $commodityPlan = $request->input('commodityPlan');
        // 查询目标产品的所有处理计划进行作废
        $commodityPlans = CommodityPlan::query()
            ->where('to_commodity_id', $commodityPlan->to_commodity_id)
            ->get();

        foreach ($commodityPlans as $commodityPlan) {
            $commodityPlan->cancel();
        }

        return $this->response([], "操作成功");
    }
}
