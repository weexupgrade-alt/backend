<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskBulkWarehouseEntriesDelete;
use Illuminate\Http\Request;

class WarehouseEntriesController extends \App\Http\Controllers\Home\WarehouseEntriesController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;
}
