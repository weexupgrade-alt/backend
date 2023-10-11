<?php

namespace App\Http\Controllers\Home;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommoditiesController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    // 小转大
    public function changeType($id, Request $request)
    {
        $newBarCode = $request->input('newBarCode');
        $changeCount = $request->input('count');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $commodity = $this->findResourceById($id);

        if (!$changeCount || !$newBarCode) {
            return $this->response([], '转换失败, 转换数量必须大于0. 大宗条码必填. ', 400);
        }

        $sortingCount = $commodity->sortingCountByWarehouse($warehouseId);
        $total = $commodity->totalCountByWarehouse($warehouseId);
        if ($changeCount > $total - $sortingCount){
            return $this->response([], "库存不足以下架，总库存：$total,锁定库存: $sortingCount, 需要下架: $changeCount ", 422);
        }

        $commodityTotalCount = $commodity->totalCountByWarehouse($warehouseId);
        if ($changeCount > $commodityTotalCount) {
            return $this->response([], '转换失败, 库存数量不足. 库存数量为' . $commodityTotalCount, 400);
        }

        DB::transaction(function () use ($commodity, $changeCount, $warehouseId, $newBarCode) {
            $bulkCommodity = BulkCommodity::where('barCode', $newBarCode)->first();

            if ($bulkCommodity && $bulkCommodity->user_id != \auth()->id()) {
                throw new LogicException("Barcode is exists, please choose new one.");
            }

            try {
                $commodity->toBulkCommodity($changeCount, $warehouseId, $newBarCode);
            } catch (UserStatementException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });

        return $this->response("提交小转发请求成功, 请等待管理员操作.");
    }
}
