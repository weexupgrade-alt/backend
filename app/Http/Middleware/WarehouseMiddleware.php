<?php

namespace App\Http\Middleware;

use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;
use App\Warehouse;
use Closure;
use Illuminate\Http\Request;

class WarehouseMiddleware
{
    use ResponseJSON;

    public function handle(Request $request, Closure $next)
    {

        // 判断有无提交 warehouse_id ，可能是通过 warehouse_id 或 warehouseId
        $warehouse_id = $request->input('warehouse_id');
        if (empty($warehouse_id)) {
            $warehouse_id = $request->input('warehouseId');
        }

        if (!empty($warehouse_id) && Warehouse::isDisable($warehouse_id)) {
            return $this->response([], Helper::trans('warehouse.handle.disabled'), 422);
        }
        return $next($request);
    }
}
