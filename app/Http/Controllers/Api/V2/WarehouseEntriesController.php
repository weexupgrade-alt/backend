<?php

namespace App\Http\Controllers\Api\V2;

use App\Warehouse;
use App\WarehousesStorageCommodity;
use Auth;
use App\Commodity;
use App\CommodityWarehouse;
use App\User;
use Illuminate\Support\Facades\Redis;

class WarehouseEntriesController extends ApiController
{
    use Traits\WarehouseEntriesController;

}
