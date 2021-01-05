<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\InventoryLog;
use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use Illuminate\Http\Request;
use stdClass;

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

    public function doPutAway(Request $request)
    {
        $id = $request->input('id');

        // [{id: 195355,count: 50,commodity_id: 86702,box_id: 191759}]
        // 实到的箱子以及货物（每20箱占据一个箱子储位）
        $boxItems = $request->input('boxItems');

        // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
        $isTruck = $request->input('isTruck', false);
        $arrivedTruckCount = $request->input('arrivedTruckCount');

        // 是否为转运，转运头程占据转运专用的箱子储位或卡车储位
        $isTransport = $request->input('isTransport', false);

        $warehouseEntry = $this->findResourceById($id);
        $labels = [];

        if (!$warehouseEntry) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }

        if (!$isTruck && $arrivedTruckCount) {
            return $this->response([], '只有卡车批次才可设置卡车卡板数', 400);
        }

        if ($arrivedTruckCount > $warehouseEntry->boxes()->count()) {
            return $this->response([], '卡车批次的卡板数必须小于或等于入库单所分的箱数', 400);
        }

        if ($warehouseEntry->state == BulkWarehouseEntry::STATE_ON_SHELVES && $warehouseEntry->is_truck) {
            return $this->response([], '该入库单已上架且为卡车批次，不可重复上架', 400);
        }

        if ($warehouseEntry->state == BulkWarehouseEntry::STATE_ON_SHELVES && $warehouseEntry->is_transport != $isTransport) {
            return $this->response([], '该入库单已上架且为转运，不可修改为非转运', 400);
        }

        \DB::transaction(function ()  use (&$labels, $warehouseEntry, $boxItems, $isTruck, $arrivedTruckCount, $isTransport) {
            $warehouseBoxCollect = $warehouseEntry->transformToStorageBoxes($boxItems, $isTruck, $arrivedTruckCount, $isTransport);
            foreach ($warehouseBoxCollect as $warehouseBox) {
                $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY);
                $manager->setMeta(["entryId" => $warehouseEntry->entryId]);
                $manager->doInventory();

                $container = $manager->result;
                $key = $warehouseBox->getMeta('key');
                $box = $warehouseBox->getMeta('box');
                $container->sort_image_url = $warehouseEntry->sortImageUrl($key, $box, $container->container_id);
                $labels[] = $container;
            }

            // 只更新已选择且已上架的箱子中的货物数
            foreach ($boxItems as $boxItem) {
                $item = BulkWarehouseEntryBoxItem::find($boxItem['id']);
                $item->check($boxItem['count']);
            }

            $warehouseEntry->state = BulkWarehouseEntry::STATE_ON_SHELVES;
            $warehouseEntry->is_truck = $isTruck;
            $warehouseEntry->is_transport = $isTransport;
            $warehouseEntry->save();
            $warehouseEntry->saveStateTable();
        });

        return $this->response($labels);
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
