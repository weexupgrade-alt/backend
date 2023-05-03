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
        } else {
            return $this->_spreadBatchCommonDeal($request, $currentState, BTaskBulkWarehouseEntriesDelete::class);
        }
    }
}
