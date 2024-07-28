<?php

namespace App\Http\Controllers\Home;

use App\BulkCommodity;
use App\Commodity;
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

        // 验证大宗条码是否符合规则，避免出现条码为中文的情况
        $this->validate($request, [
            'newBarCode' => ['required', 'letters'],
        ]);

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
                // 往「唯一产品」表插入一份
                $uniqueCommodity = new UniqueCommodity($bulkCommodity->toArray());
                $uniqueCommodity->id = $bulkCommodity->id;
                $uniqueCommodity->save();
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
