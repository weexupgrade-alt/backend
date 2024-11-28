<?php

namespace App\Http\Controllers\Admin;

use App\InboundOrder;
use App\InboundOrderBoxItem;

/**
 * @deprecated
 * 没有路由引用到这个控制器了
 */
class BulkWarehouseEntryBoxItemsController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntryBoxItemsController;

    protected function getResourceModelName()
    {
        return InboundOrderBoxItem::class;
    }

    public function show($id)
    {
        $item = $this->findResourceById($id);
        $data = [
            'item' => $item->toArray(),
        ];

        return $this->response($data);
    }
}
