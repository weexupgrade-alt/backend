<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Exceptions\InventoryException;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\ModelLog;
use App\Models\WarehouseStorageTask;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkCommodityStorageRecordsExcelWriter;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\UniqueCommodity;
use App\User;
use App\UserBill;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use Auth;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class CommoditiesController extends \App\Http\Controllers\Home\CommoditiesController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

}
