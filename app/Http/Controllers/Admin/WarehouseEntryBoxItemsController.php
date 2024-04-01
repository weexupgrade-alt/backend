<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\WarehouseEntryBoxItemController\ShowRequest;

class WarehouseEntryBoxItemsController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntryBoxItemsController;

    public function show($id, ShowRequest $request)
    {
        $item = $this->findResourceById($id);
        $data = [
            'item' => $item->toArray(),
            'containerId' => null,
        ];
        return $this->response($data);
    }
}
