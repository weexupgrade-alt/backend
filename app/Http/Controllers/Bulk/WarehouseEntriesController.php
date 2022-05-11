<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskBulkWarehouseEntriesDelete;
use Illuminate\Http\Request;

class WarehouseEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;

    protected function getResourceModelName()
    {
        return BulkWarehouseEntry::class;
    }

    protected function getCommodities()
    {
        return \Auth::user()->bulkCommodities;
    }

    protected function getCommodityModelName()
    {
        return BulkCommodity::class;
    }

    protected function getWarehouseEntryBoxModelName()
    {
        return BulkWarehouseEntryBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return BulkWarehouseEntryBoxItem::class;
    }

    protected function routeNameSpace()
    {
        return 'bulk.warehouse-entries';
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //目前用户访问列表的时候，默认是草稿
        //$currentState = $request->input('state', BulkWarehouseEntry::STATE_DRAFT);
        $currentState = $request->input('state');
        if (!$currentState || !in_array($currentState, [BulkWarehouseEntry::STATE_DRAFT])) {
            throw new LogicException('请先选择合适的状态。');
        }else {
            return $this->_spreadBatchCommonDeal($request, $currentState, BTaskBulkWarehouseEntriesDelete::class);
        }
    }

    // 查询大宗库存
    public function warehouseCommodities(Request $request){
        $barCode = $request->input('barCode');
        $full = $request->input('full');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $query = $this->getResourceQuery();

        if ($full) {
            $query = $query->withoutDisabled();
        }

        $commoditiesQuery = $query->where('user_id', Auth::user()->id)->orderBy('id');

        if ($isEnabled == 'true') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'enabled');
        } else if ($isEnabled == 'false') {
            $commoditiesQuery = $commoditiesQuery->where('state', 'disabled');
        }

        if ($barCode) {
            $commoditiesQuery = $commoditiesQuery->bySKU($barCode);
        }

        if ($categoryId) {
            $commoditiesQuery = $commoditiesQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commoditiesQuery = $commoditiesQuery->where('declareChineseName', 'like', '%' . $name . '%')->orWhere('declareEnglishName', 'like', '%' . $name . '%')->where('user_id', Auth::user()->id)->orderBy('id');
        }

        if ($exportExcel) {
            if ($ids) {
                $commoditiesQuery->whereIn('id', explode(',', $ids));
            }

            return (new CommodityWriter(
                ['resources' => $commoditiesQuery->get(), 'warehouseId' => $warehouseId],
                Auth::user()->id . '产品列表.csv'
            ))->download();
        }

        if ($full) {
            $commodities = $commoditiesQuery->get();
        } else {
            $commodities = $commoditiesQuery->paginate(50);
        }

        return $this->response($commodities);
    }
}
