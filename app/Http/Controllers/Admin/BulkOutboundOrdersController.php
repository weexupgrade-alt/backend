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

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    protected function dealCommonQueries(Request $request, array $search, bool $isQueryWarehouse)
    {
        $warehouseId    = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');
        $state    = $request->input('search-equals-state'); //为了是否删除的筛选, 其他的筛选在 ChainQuerySearch 做了
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $multiOrderIdOrTrackingNo = $request->input('multiOrderIdOrTrackingNo');

        $searchOpLimits = [
            'multiEquals' => ['orderId'],
            'relatesMultiEquals' => ['boxes|tracking_no'],
        ];
        $query = $this->chainQueryFromSearch(BulkOutboundOrder::query(), $search, $searchOpLimits)
            ->where('is_mws', false);

        if ($isQueryWarehouse) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($state) {
            if ($state == 'deleted') {
                $query->onlyTrashed();
            }
        } else {
            $query->withTrashed();
        }

        if ($multiSkuOrBarCode) {
            $query->whereHas(
                'items.commodity',
                function ($q) use ($multiSkuOrBarCode) {
                    $querySkus = explode(',', $multiSkuOrBarCode);
                    if (count($querySkus) > 1) {
                        $q->whereIn('SKU', $querySkus)->orWhereIn('barCode', $querySkus);
                    } else {
                        $qSku = array_pop($querySkus);
                        $q->where('SKU', 'like', '%' . $qSku . '%')->orWhere('barCode', 'like', '%' . $qSku . '%');
                    }
                }
            );
        }

        if ($multiOrderIdOrTrackingNo) {
            $queryOrderIdsOrTrackingNos = explode(',', $multiOrderIdOrTrackingNo);

            $query->where(function ($_query) use ($queryOrderIdsOrTrackingNos) {
                $_query->whereHas('boxes', function ($__query) use ($queryOrderIdsOrTrackingNos) {
                    $__query->whereIn('tracking_no', $queryOrderIdsOrTrackingNos);
                })
                ->orWhereIn('orderId', $queryOrderIdsOrTrackingNos);
            });
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to   = Carbon::parse($endDate)->endOfDay();

            $query->whereBetween('created_at', [$from, $to]);
        }

        $query->setEagerLoads([]);

        return $query;
    }


    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //如果没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        $currentState = $request->input('search-equals-state');
        if (!$currentState || in_array($currentState, BulkOutboundOrder::adminCanNotDeleteStates())) { //注意是canNot的状态
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, BTaskAdminBulkOutboundOrdersDelete::class);
        }
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws Exception
     */
    // phpcs:ignore
    public function spreadBatchCommonDeal(Request $request, $serviceClass)
    {
        $preCheck = $request->input('preCheck', true);
        $search = $request->all();
        $isQueryWarehouse = true;
        $query = $this->dealCommonQueries($request, $search, $isQueryWarehouse);
        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //只是获取可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
            }
        } else {
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, $this->currentUser(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }


}
