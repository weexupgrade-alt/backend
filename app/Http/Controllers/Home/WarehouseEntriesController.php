<?php

namespace App\Http\Controllers\Home;

use App\Http\Requests\Home\WarehouseEntriesController\SpreadBatchDeleteRequest;
use App\Services\Business\BackendTask\BTaskWarehouseEntriesDelete;

class WarehouseEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;

    protected function getResourceQuery()
    {
        return $this->getResourceModel()->query()->where('user_id', \auth()->id());
    }

    public function spreadBatchDelete(SpreadBatchDeleteRequest $request)
    {
        $currentState = $request->input('state');
        return $this->spreadBatchCommonDeal($request, $currentState, BTaskWarehouseEntriesDelete::class);
    }
}
