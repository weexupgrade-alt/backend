<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Http\Requests\Admin\WarehouseEntries\BindBoxTrackingRequest;
use App\Http\Requests\Admin\WarehouseEntries\PreprocessInboundBoxRequest;
use App\Http\Requests\Admin\WarehouseEntries\ReceivedBoxesRequest;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageInfoRequest;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageLargeVolumeInfoRequest;
use App\Http\Requests\Admin\WarehouseEntries\SpreadBatchDeleteRequest;
use App\Http\Requests\Admin\WarehouseEntries\UploadFileCompleteStockTakeRequest;
use App\InboundOrder;
use App\InboundOrderBox;
use App\MessageHelper;
use App\Services\Business\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\Business\InboundOrder\ShelvesStorage\ShelvesStorageService;
use App\Services\Business\InboundOrder\StockTake\StockTakeService;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use Illuminate\Http\JsonResponse;

class WarehouseEntriesController extends BaseController
{
    use AdminWarehouseEntriesController;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    public function spreadBatchDelete(SpreadBatchDeleteRequest $request)
    {
        $currentState = $request->input('state');
        return $this->spreadBatchCommonDeal($request, $currentState, BTaskAdminWarehouseEntriesDelete::class);
    }

    /**
     * 获取上架单储位推荐信息
     * @param ShelvesStorageInfoRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function shelvesStorageInfo(ShelvesStorageInfoRequest $request)
    {
        $requestData = $request->all();

        $service = ShelvesStorageService::getService('mix', $requestData);
        $data = $service->handle();
        return $this->response(compact('data'));
    }

    /**
     * 获取超大体积上架单储位推荐信息
     * 这是个简易版的推荐储位上架，仅针对超大体积商品，可以去掉多余的通用逻辑
     * @param ShelvesStorageLargeVolumeInfoRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function shelvesStorageLargeVolumeInfo(ShelvesStorageLargeVolumeInfoRequest $request)
    {
        $requestData = $request->all();
        $service = ShelvesStorageService::getService('large_volume', $requestData);
        $data = $service->handle();

        return $this->response(compact('data'));
    }

    /**
     * 上传文件自动完成头程单清点
     */
    public function uploadFileCompleteStockTake(UploadFileCompleteStockTakeRequest $request)
    {
        $requestData = $request->all();

        $service = StockTakeService::getService('inbound_upload_file_stock_take', $requestData);
        $entryId = $service->handle();

        return $this->response($entryId);
    }

    /**
     * 头程箱子预处理接口
     * @param PreprocessInboundBoxRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function preprocessInboundBox(PreprocessInboundBoxRequest $request)
    {
        /** @var InboundOrderBox $box */
        $box = $request->input('box');
        // 处理箱子状态
        if ($box->canRunEvent('receive')) {
            $box->runEvent('receive');
        }
        return $this->response($box);
    }

    public function bindBoxTracking(BindBoxTrackingRequest $request)
    {
        // 进行tracking 的绑定， 以及给客户发送站内信
        /** @var InboundOrderBox $box */
        $box = $request->input('box');
        /** @var InboundOrder $inbound */
        $inbound = $request->input('inbound');
        $trackingNo = $request->input('tracking_no');

        // tracking 在半年内不能重复绑定
        $existe = InboundOrderBox::query()
            ->where('created_at', '>=', now()->subDays(180))
            ->where('tracking_no', $trackingNo)
            ->exists();
        if ($existe) {
            throw new LogicException(
                Helper::trans('warehouse-entries.bind-box-tracking.tracking-repeat')
            );
        }

        $box->tracking_no = $trackingNo;
        $box->tracking_at = now();
        $box->save();

        // 发送站内信
        MessageHelper::bindingBoxTrackingSuccess(
            $inbound->user_id,
            $inbound->entryId,
            $box->boxId,
            $trackingNo,
            $inbound->warehouse_id
        );

        return $this->response();
    }

    /**
     * 查看近期已签收箱子列表
     */
    public function receivedBoxes(ReceivedBoxesRequest $request)
    {
        $entryId = $request->input('entryId', null);
        $trackingNo = $request->input('trackingNo', null);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $userId = $request->input('userId', null);

        $query = InboundOrderBox::query()
            ->whereNotNull('tracking_no')
            ->with(['entry'])
            ->whereHas('entry', function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            })
            ->when($userId, function ($query) use ($userId) {
                $query->whereHas('entry', function ($query2) use ($userId) {
                    $query2->where('user_id', $userId);
                });
            })
            ->orderBy('tracking_at', 'desc');

        if ($entryId) {
            $query->whereHas('entry', function ($query2) use ($entryId) {
                $query2->where('entryId', $entryId);
            });
        }

        if ($trackingNo) {
            $query->where('tracking_no', $trackingNo);
        }

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve($request, ['entryId', 'trackingNo'], []);

        if ($shouldApply && $indexFrom && $indexTo) {
            $query->whereBetween('tracking_at', [$indexFrom, $indexTo]);
        }
        /** @psalm-suppress InvalidArgument */
        $data = $query->paginate(request('perPage', 20));
        return $this->response($data);
    }
}
