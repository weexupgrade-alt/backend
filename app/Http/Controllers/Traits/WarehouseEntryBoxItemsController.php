<?php

namespace App\Http\Controllers\Traits;

use App\InboundOrderBoxItem;

trait WarehouseEntryBoxItemsController
{
    use ControllerHelpers;
    use ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('model', $this->getResourceModel());
        view()->share('modelName', $this->getResourceModelName());
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    protected function getResourceModelName()
    {
        return InboundOrderBoxItem::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.warehouse-entry-box-items';
    }
}
