<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\InventoryLog;
use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use Illuminate\Http\Request;

class BulkWarehouseEntriesController extends BaseController
{
    use AdminWarehouseEntriesController;

    protected function getResourceModelName()
    {
        return BulkWarehouseEntry::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.bulk-warehouse-entries';
    }

    protected function putAwayGetUrl()
    {
        return route('admin.bulk-warehouse-entry-box-items.put-away', ['id' => 'id']);
    }

    public function putAway(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id, null, 'boxes');

        if (is_null($warehouseEntry)) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }

        return $this->response($warehouseEntry);
    }

    public function doPutAway(Request $request, $id)
    {
        $arrivedCount = $request->get('arrived_count');
        $isTruck = $request->get('is_truck');

        $warehouseEntry = $this->findResourceById($id);

        if (!$warehouseEntry || !$arrivedCount || $arrivedCount < 0) {
            return $this->response([], '实到箱数为空或未找到对应的入库单，请核对', 404);
        }

        if ($warehouseEntry->state == BulkWarehouseEntry::STATE_ON_SHELVES) {
            return $this->response([], '该入库单已上架，请核对', 400);
        }

        \DB::transaction(function ()  use ($warehouseEntry, $arrivedCount, $isTruck) {
            $warehouseBoxCollect = $warehouseEntry->splitApartItemsToBoxes($arrivedCount, $isTruck);
            foreach ($warehouseBoxCollect as $warehouseBox) {
                $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY);
                $manager->setMeta(["entryId" => $warehouseEntry->entryId]);
                $manager->doInventory();
            }

            foreach ($warehouseEntry->items as $item) {
                // 大宗头程单，更新已上架数量
                $item->mounted_count += $item->count;
                $item->save();
            }

            $warehouseEntry->state = BulkWarehouseEntry::STATE_ON_SHELVES;
            $warehouseEntry->save();
            $warehouseEntry->saveStateTable();
        });

        return $this->response();
    }

    // 货物清点
    public function itemsCheck(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if ($request->isMethod('post')) {
            $arrive = $request->json();

            \DB::transaction(function () use ($arrive, $warehouseEntry) {
                foreach ($arrive as $key => $item) {
                    $boxItem = BulkWarehouseEntryBoxItem::find($key);
                    $boxItem->real_count = $item;
                    $boxItem->save();
                }
                $warehouseEntry->count_status = 2;
                $warehouseEntry->save();
            });

            return $this->response(['redirect' => '/admin/bulk-warehouse-entries?state=on_shelves'], '清点完成');
        } else {
            if (is_null($warehouseEntry)) {
                return $this->response([], '未找到对应的入库单，请核对', 404);
            }

            $items = $warehouseEntry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response(compact('warehouseEntry', 'items'));
        }
    }
}
