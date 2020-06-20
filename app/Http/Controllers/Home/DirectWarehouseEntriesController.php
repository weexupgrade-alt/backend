<?php

namespace App\Http\Controllers\Home;

use App\DirectOrder;

class DirectWarehouseEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;

    public function create()
    {
        if (!\Auth::user()->can_use_direct_order) {
            return $this->response([], '未开通虚拟仓服务', 400);
        }

        $directOrders = DirectOrder::query()->where('user_id', \Auth::user()->id)->whereNull('entry_id')->get();

        return $this->response([
            'data' => $directOrders,
            'meta' => [
                'createUrl' => route('home.warehouse-entries.store'),
                'redirectUrl' => route('home.warehouse-entries.index'),
                'uploadUrl' => route('home.warehouse-entries.batch-store'),
            ]
        ]);
    }
}
