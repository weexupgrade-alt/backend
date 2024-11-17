<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Requests\Admin\BulkOutboundOrders\CreateAddtionPriceRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\EditTrackingRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\GetBoxPageDataRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\GetLastPrintedAtRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\IndexRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\PrintPickListRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\PrintSubBoxListRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\ShowRequest;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use App\Jobs\Kafka\AdminBulkOutboundOrderPrintLabels;
use App\PackingMaterial;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrdersExcelWriter;
use App\Services\AsyncTask\ExcelWriter\ClientWarehouseEntryExcelWriter;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrdersDelete;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use App\Services\ExcelWriter\BulkOutboundOrderWriter;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Services\WeChatService;
use App\Traits\ImagesToPdf;
use App\WxUser;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\BackendTask;
use App\Http\Requests\Admin\BulkOutboundOrders\ParcelImgArchiveRequest;
use App\Models\WarehousesStorageCommoditiesBacklog;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\Container\BindingResolutionException;

class BulkOutboundOrdersController extends BaseController
{
    use ImagesToPdf;
}
