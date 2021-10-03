<?php

namespace App\Http\Controllers\Traits;

use App\Http\Controllers\Traits\ControllerHelpers;
use App\Services\Inventory\WarehouseManager;
use App\InventoryLog;
use App\MessageHelper;
use App\WarehouseEntry;
use Illuminate\Http\Request;
use App\WarehouseEntryBoxItem;
use DB;
use LogicException;

trait WarehouseEntryBoxItemsController
{
    use ControllerHelpers, ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('model', $this->getResourceModel());
        view()->share('modelName', $this->getResourceModelName());
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    protected function getResourceModelName()
    {
        return WarehouseEntryBoxItem::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.warehouse-entry-box-items';
    }
}
