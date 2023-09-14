<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskWarehouseEntriesDelete;
use App\WarehouseEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WarehouseEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;

    protected function getResourceQuery()
    {
        return $this->getResourceModel()->query()->where('user_id', \auth()->id());
    }

    protected function getCommodities()
    {
        return Auth::user()->commodities()->withoutDisabled()->get();
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //目前用户访问列表的时候，默认是草稿
        $currentState = $request->input('state');
        //$currentState = $request->input('state', WarehouseEntry::STATE_DRAFT);
        if (!$currentState || !in_array($currentState, [WarehouseEntry::STATE_DRAFT])) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, $currentState, BTaskWarehouseEntriesDelete::class);
        }
    }
}
