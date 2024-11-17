<?php

namespace App\Http\Controllers\Bulk;

use App\Commodity;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskBulkWarehouseEntriesDelete;
use Illuminate\Http\Request;

class WarehouseEntriesController extends \App\Http\Controllers\Home\WarehouseEntriesController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;
}
