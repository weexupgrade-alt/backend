<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\DirectOrdersController\ShowRequest;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\DirectOrder;

/**
 * @deprecated
 */
class DirectOrdersController extends BaseController
{
    public function show($id, ShowRequest $request)
    {
        $order = DirectOrder::withTrashed()->with('items.commodity')->find($id);

        $this->response($order);
    }
}
