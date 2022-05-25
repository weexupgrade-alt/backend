<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\InventoryException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\InventoryLog;
use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskAdminBulkWarehouseEntriesDelete;
use Illuminate\Http\Request;
use stdClass;

class BulkWarehouseEntriesController extends BaseController
{
    use AdminWarehouseEntriesController;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    protected function getResourceModelName()
    {
        return BulkWarehouseEntry::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.bulk-warehouse-entries';
    }

    public function doPutAway(Request $request)
    {
        $id = $request->input('id');

        // 货柜规格，影响头程计费
        $containerStandard = $request->input('containerStandard');

        // [{id: 195355,count: 50,commodity_id: 86702,box_id: 191759}]
        // 实到的箱子以及货物（每20箱占据一个箱子储位）
        $boxItems = $request->input('boxItems');

        // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
        $isTruck = $request->input('isTruck', false);
        $arrivedTruckCount = $request->input('arrivedTruckCount');

        // 是否为转运，转运头程占据转运专用的箱子储位或卡车储位
        $isTransport = $request->input('isTransport', false);

        $entry = $this->findResourceById($id);

        if (!$entry) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }

        if (!$containerStandard && $entry->entry_type == BulkWarehouseEntry::TYPE_FULL) {
            return $this->response([], '货柜规格必填', 400);
        }

        if (!$isTruck && $arrivedTruckCount) {
            return $this->response([], '只有卡车批次才可设置卡车卡板数', 400);
        }

        if ($entry->state == BulkWarehouseEntry::STATE_ON_SHELVES && $entry->is_truck) {
            return $this->response([], '该入库单已上架且为卡车批次，不可重复上架', 400);
        }

        if ($entry->state == BulkWarehouseEntry::STATE_ON_SHELVES && $entry->is_transport != $isTransport) {
            return $this->response([], '该入库单已上架且为转运，不可修改为非转运', 400);
        }

        if ($entry->state == BulkWarehouseEntry::STATE_ON_SHELVES && $entry->container_standard != $containerStandard) {
            return $this->response([], '该入库单已上架且设置货柜规格为' . $entry->container_standard . '，不可修改为' . $containerStandard, 400);
        }

        try {
            $labels = $entry->runCharge([$boxItems, $containerStandard, $isTruck, $arrivedTruckCount, $isTransport]);
        } catch (\Exception $exception) {
            if (!$exception instanceof LogicException && !$exception instanceof InventoryException) {
                Helper::writeLog('put_away', Helper::exceptionMsg($exception));
            }
            throw new LogicException($exception->getMessage());
        }

        return $this->response($labels);
    }

    // 货物清点
    public function itemsCheck(Request $request, $id)
    {
        $entry = $this->findResourceById($id);
        if ($request->isMethod('post')) {
            $arrive = $request->json();

            \DB::transaction(function () use ($arrive, $entry) {
                foreach ($arrive as $key => $item) {
                    $boxItem = BulkWarehouseEntryBoxItem::find($key);
                    $boxItem->real_count = $item;
                    $boxItem->save();
                }
                $entry->count_status = 2;
                $entry->save();
            });

            return $this->response(['redirect' => '/admin/bulk-warehouse-entries?state=on_shelves'], '清点完成');
        } else {
            if (is_null($entry)) {
                return $this->response([], '未找到对应的入库单，请核对', 404);
            }

            $items = $entry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response(compact('warehouseEntry', 'items'));
        }
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        $currentState = $request->input('state');
        if (!$currentState || !in_array($currentState, BulkWarehouseEntry::adminCanDeleteStates())) {
            throw new LogicException('请先选择合适的状态。');
        }else {
            return $this->_spreadBatchCommonDeal($request, $currentState, BTaskAdminBulkWarehouseEntriesDelete::class);
        }
    }
}
