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
}
