<?php

namespace App\Http\Controllers\Admin;

use App\WarehouseEntry;
use App\WarehouseEntryBoxItem;

class BulkWarehouseEntryBoxItemsController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntryBoxItemsController;

    protected function getResourceModelName()
    {
        return WarehouseEntryBoxItem::class;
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
