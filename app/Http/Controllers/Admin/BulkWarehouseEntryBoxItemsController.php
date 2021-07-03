<?php

namespace App\Http\Controllers\Admin;

use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;

class BulkWarehouseEntryBoxItemsController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntryBoxItemsController;

    protected function getResourceModelName()
    {
        return BulkWarehouseEntryBoxItem::class;
    }

    public function show($id)
    {
        $item = $this->findResourceById($id);
        $data = [
            'item' => $item->toArray(),
        ];

        return $this->response($data);
    }

    // TODO 2021-05-29 前端确认不再使用，废弃
    // protected function putAwayItem($item, $count)
    // {
    //     $order = $item->box->entry;

    //     $commodity = $item->commodity;
    //     $commodity->putAway($count, $order->warehouse_id, [
    //         'entry_id' => $item->box->entry->entryId
    //     ]);

    //     if ($order->allMounted()) {
    //         $order->state = BulkWarehouseEntry::STATE_ON_SHELVES;
    //         $order->save();
    //     }

    //     return [];
    // }
}
