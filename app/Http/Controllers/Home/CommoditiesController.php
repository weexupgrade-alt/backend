<?php

namespace App\Http\Controllers\Home;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\MessageHelper;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\UniqueCommodity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommoditiesController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    // 小转大
    public function changeType($id, Request $request)
    {
        $changeCount = $request->input('count');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $commodity = $this->findResourceById($id);

        // 如果产品正处于合并期间，则不允许操作小转大
        CommodityMergeBuCreatedObserver::isCommodityExits($commodity->id);

        if (!$changeCount || $changeCount <= 0) {
            return $this->response([], '转换失败, 转换数量必须大于0. 大宗条码必填. ', 400);
        }

        $commodity->canDeduceCount($changeCount, $warehouseId);

        $commodityTotalCount = $commodity->totalCountByWarehouse($warehouseId);
        if ($changeCount > $commodityTotalCount) {
            throw new LogicException("可用库存不足（{$commodityTotalCount}），转换失败");
        }

        DB::transaction(function () use ($commodity, $changeCount, $warehouseId) {
            $bulkCommodity = BulkCommodity::where('SKU', $commodity->SKU)->first();

            if ($bulkCommodity && $bulkCommodity->user_id != \auth()->id()) {
                throw new LogicException("SKU is exists, please choose new one.");
            }

            // 如果大宗商品不存在，在此新建
            if (!$bulkCommodity) {
                $data = $commodity->toArray();
                $attributes = Commodity::changeAbleColumns();

                // 筛选能够作为转化参数的数据
                $data = array_filter($data, function ($v, $key) use ($attributes) {
                    return in_array($key, $attributes);
                }, ARRAY_FILTER_USE_BOTH);
                $bulkCommodity = new BulkCommodity($data);
                $bulkCommodity->barCode = $commodity->barCode;
                $bulkCommodity->SKU = $commodity->SKU;
                $bulkCommodity->save();

                // 判断小包商品是否存在保留类型的产品处理计划
                $commodityPlan =  CommodityPlan::query()
                    ->where('from_commodity_id', $commodity->id)
                    ->where('plan_type', CommodityPlan::PLAN_TYPE_PRESERVE)
                    ->first();

                //  存在保留类型的产品处理计划，则把原来的保留计划更新为合并类型，并为小包商品创建一个合并类型的计划，目标商品和大宗商品保持一致
                if ($commodityPlan) {
                    $commodityPlan->plan_type = CommodityPlan::PLAN_TYPE_MERGE;
                    $commodityPlan->save();

                    CommodityPlan::create([
                        'plan_type'         => CommodityPlan::PLAN_TYPE_MERGE,
                        'state'             => CommodityPlan::STATE_PROCESSED,
                        'user_id'           => $bulkCommodity->user_id,
                        'from_commodity_id' => $bulkCommodity->id,
                        'to_commodity_id'   => $commodityPlan->to_commodity_id,
                        'from_SKU'          => $bulkCommodity->SKU,
                        'from_barCode'      => $bulkCommodity->barCode,
                    ]);

                    // 把大宗商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
                    $bulkCommodity->unique_commodity_id = $commodityPlan->to_commodity_id;
                    $bulkCommodity->save();
                } else {
                    // 不存在保留计划，小包商品 unique_commodity_id 有值，把大宗商品的 unique_commodity_id 更新为该值
                    if ($commodity->unique_commodity_id) {
                        $bulkCommodity->unique_commodity_id = $commodity->unique_commodity_id;
                        $bulkCommodity->save();
                    } else {
                        // 不存在保留计划且小包商品 unique_commodity_id 为 null 抛出错误
                        throw new LogicException("小包商品没有对应的「唯一产品」请检查", 422);
                    }
                }
            }

            try {
                $commodity->toBulkCommodity($changeCount, $warehouseId);
            } catch (UserStatementException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });

        MessageHelper::notifyCreateCommodityChangeType('小转大', $commodity->user_id, $warehouseId);
        return $this->response("任务创建成功，请耐心等待仓库进行处理.");
    }
}
