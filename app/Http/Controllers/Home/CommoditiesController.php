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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommoditiesController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    // @update 20240916 小转大功能关闭
    // 小转大
//    public function changeType($id, Request $request)
//    {
//        $changeCount = $request->input('count');
//        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
//
//        $commodity = $this->findResourceById($id);
//
//        // 如果产品正处于合并期间，则不允许操作小转大
//        CommodityMergeBuCreatedObserver::isCommodityExits($commodity->id);
//
//        if (!$changeCount || $changeCount <= 0) {
//            return $this->response([], '转换失败, 转换数量必须大于0. 大宗条码必填. ', 400);
//        }
//
//        $commodity->canDeduceCount($changeCount, $warehouseId);
//
//        $commodityTotalCount = $commodity->totalCountByWarehouse($warehouseId);
//        if ($changeCount > $commodityTotalCount) {
//            throw new LogicException("可用库存不足（{$commodityTotalCount}），转换失败");
//        }
//
//        DB::transaction(function () use ($commodity, $changeCount, $warehouseId) {
//            $bulkCommodities = BulkCommodity::query()
//                ->where('SKU', $commodity->SKU)
//                ->get();
//
//            $bulkCommodity = null;
//            if (1 == $bulkCommodities->count()) {
//                $bulkCommodity = $bulkCommodities[0];
//            }
//
//            if ($bulkCommodity && $bulkCommodity->user_id != \auth()->id()) {
//                throw new LogicException("SKU is exists, please choose new one.");
//            }
//
//            // 如果需要转换的大宗产品被禁用，那么需要进行一个警告
//            if ($bulkCommodity && $bulkCommodity->state == 'disabled') {
//                throw new LogicException("对应大宗产品sku：{$commodity->SKU}，已经禁用，请启用后重新开始转换");
//            }
//
//            // 如果大宗商品不存在，在此新建
//            if (!$bulkCommodity) {
//                if (
//                    CommodityPlan::query()
//                        ->where('from_commodity_id', $commodity->id)
//                        ->whereIn('state', [
//                            CommodityPlan::STATE_DRAFT,
//                            CommodityPlan::STATE_PROCESSING,
//                            CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
//                        ])
//                        ->exists()
//                ) {
//                    throw new LogicException("不能进行转换，小包商品有进行中的产品处理计划", 422);
//                }
//
//                $data = $commodity->toArray();
//                $attributes = Commodity::changeAbleColumns();
//
//                // 筛选能够作为转化参数的数据
//                $data = array_filter($data, function ($v, $key) use ($attributes) {
//                    return in_array($key, $attributes);
//                }, ARRAY_FILTER_USE_BOTH);
//                $bulkCommodity = new BulkCommodity($data);
//                $bulkCommodity->barCode = $commodity->barCode;
//                $bulkCommodity->SKU = $commodity->SKU;
//                // 后期通过 unique_commodity_id 关联关系来进行最终合并
//                $bulkCommodity->unique_commodity_id = $commodity->unique_commodity_id;
//                $bulkCommodity->save();
//            }
//
//            try {
//                $commodity->toBulkCommodity($changeCount, $warehouseId);
//            } catch (UserStatementException $exception) {
//                throw new LogicException($exception->getMessage());
//            }
//        });
//
//        MessageHelper::notifyCreateCommodityChangeType('小转大', $commodity->user_id, $warehouseId);
//        return $this->response("任务创建成功，请耐心等待仓库进行处理.");
//    }
}
