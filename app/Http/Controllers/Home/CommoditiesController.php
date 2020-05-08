<?php

namespace App\Http\Controllers\Home;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use Illuminate\Http\Request;

class CommoditiesController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    //小转大
    public function changeType($id, Request $request)
    {
        $newBarCode = $request->input('newBarCode');
        $changeCount = $request->input('count');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $commodity = $this->findResourceById($id);

        if (!$changeCount || !$newBarCode) {
            Helper::flashMessage('转换失败, 转换数量必须大于0. 大宗条码必填. ', 'danger');
            return back();
        }

        $commodityTotalCount = $commodity->totalCountByWarehouse($warehouseId);
        if ($changeCount > $commodityTotalCount) {
            Helper::flashMessage('转换失败, 库存数量不足. 库存数量为' . $commodityTotalCount, 'danger');
            return back();
        }

        \DB::transaction(function () use ($commodity, $changeCount, $warehouseId, $newBarCode) {
            $bulkCommodity = BulkCommodity::query()
                ->where('barCode', $newBarCode)
                ->where('user_id', \Auth::user()->id)
                ->first();

            $data = $commodity->toArray();
            $attributes = Commodity::changeAbleColumns();

            // 筛选能够作为转化参数的数据
            $data = array_filter($data, function ($v, $key) use ($attributes) {
                return in_array($key, $attributes);
            }, ARRAY_FILTER_USE_BOTH);

            if (!$bulkCommodity) {
                $bulkCommodity = new BulkCommodity($data);
                $bulkCommodity->barCode = $newBarCode;
                $bulkCommodity->save();
            }

            try {
                $commodity->toBulkCommodity($changeCount, $warehouseId, $bulkCommodity);
            } catch (UserStatementException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });

        return response()->json();
    }
}
