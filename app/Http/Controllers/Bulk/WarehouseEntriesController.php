<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;

class WarehouseEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;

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

    protected function routeNameSpace()
    {
        return 'bulk.warehouse-entries';
    }
}
