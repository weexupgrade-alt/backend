<?php

namespace App\Http\Controllers\Traits;

use App\Http\Controllers\Traits\ControllerHelpers;
use App\Services\Inventory\WarehouseManager;
use App\InventoryLog;
use App\MessageHelper;
use App\WarehouseEntry;
use Illuminate\Http\Request;
use App\WarehouseEntryBoxItem;
use DB;
use LogicException;

trait WarehouseEntryBoxItemsController
{
    use ControllerHelpers, ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('model', $this->getResourceModel());
        view()->share('modelName', $this->getResourceModelName());
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    protected function getResourceModelName()
    {
        return WarehouseEntryBoxItem::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.warehouse-entry-box-items';
    }

    // TODO 2021-05-29 前端确认不再使用，废弃
    // public function putAway($id, Request $request)
    // {
    //     $count = $request->input('mount_count');
    //     $adjustParams = $request->input('adjustParams');

    //     $result = null;

    //     DB::transaction(function () use ($id, $count, $adjustParams, &$result) {
    //         $item = $this->findResourceById($id);
    //         $item->mounted_count = $count + $item->mounted_count;
    //         $item->save();

    //         $commodity = $item->commodity;
    //         if (isset($adjustParams['height'])) {
    //             $commodity->height = $adjustParams['height'];
    //         }

    //         if (isset($adjustParams['length'])) {
    //             $commodity->length = $adjustParams['length'];
    //         }

    //         if (isset($adjustParams['width'])) {
    //             $commodity->width = $adjustParams['width'];
    //         }

    //         if (isset($adjustParams['weight'])) {
    //             $commodity->weight = $adjustParams['weight'];
    //         }

    //         $commodity->save();

    //         //增加库存
    //         $result = $this->putAwayItem($item, $count);
    //     });

    //     return $this->response($result);
    // }

    // protected function putAwayItem($item, $count)
    // {
    //     $order = $item->box->entry;

    //     $manager = new WarehouseManager();
    //     $result = $manager->putAway(
    //         $item->commodity->id,
    //         $order->warehouse_id,
    //         $count,
    //         InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
    //         $order->entryId
    //     );

    //     if ($order->allMounted()) {
    //         $order->state = WarehouseEntry::STATE_ON_SHELVES;
    //         $order->save();

    //         MessageHelper::createEntryReceivedMessages($order->user_id, $order->id);
    //     }

    //     return $result;
    // }
}
