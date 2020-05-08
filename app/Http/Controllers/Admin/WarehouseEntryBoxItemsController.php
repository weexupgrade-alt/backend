<?php

namespace App\Http\Controllers\Admin;

class WarehouseEntryBoxItemsController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntryBoxItemsController;

    public function show($id)
    {
        $item = $this->findResourceById($id);
        $data = [
            'item' => $item->toArray(),
            'containerId' => null,
        ];
        return response()->json($data);
    }
}
