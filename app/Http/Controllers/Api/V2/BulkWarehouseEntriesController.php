<?php

namespace App\Http\Controllers\Api\V2;

use App\Commodity;
use App\InboundOrder;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskBulkWarehouseEntriesDelete;
use Illuminate\Http\Request;

class BulkWarehouseEntriesController extends ApiController
{
    use Traits\WarehouseEntriesController;

    protected function getResourceModelName()
    {
        return InboundOrder::class;
    }

    protected function getWarehouseEntryBoxModelName()
    {
        return WarehouseEntryBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return WarehouseEntryBoxItem::class;
    }
}
