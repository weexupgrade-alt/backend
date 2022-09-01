<?php

namespace App\Http\Controllers\Api\V2;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskBulkWarehouseEntriesDelete;
use Illuminate\Http\Request;

class BulkWarehouseEntriesController extends ApiController
{
    use Traits\WarehouseEntriesController;

    protected function getResourceModelName()
    {
        return BulkWarehouseEntry::class;
    }

    protected function getCommodities()
    {
        return \Auth::user()->bulkCommodities;
    }

    protected function getCommodityModelName()
    {
        return BulkCommodity::class;
    }

    protected function getWarehouseEntryBoxModelName()
    {
        return BulkWarehouseEntryBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return BulkWarehouseEntryBoxItem::class;
    }

}
