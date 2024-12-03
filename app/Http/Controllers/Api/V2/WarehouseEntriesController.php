<?php

namespace App\Http\Controllers\Api\V2;

use App\Warehouse;
use App\WarehouseStorageBoxCommodity;
use Auth;
use App\Commodity;
use App\CommodityWarehouse;
use App\User;
use Illuminate\Support\Facades\Redis;

/**
 * @deprecated  v2 接口的初衷应该不包含这个接口，是从v1直接复制过来了
 */
class WarehouseEntriesController extends ApiController
{
    use Traits\WarehouseEntriesController;
}
