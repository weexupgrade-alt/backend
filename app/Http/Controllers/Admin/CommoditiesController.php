<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Traits\AdminCommoditiesController;

class CommoditiesController extends BaseController
{
    use AdminCommoditiesController;

    protected function routeNameSpace()
    {
        return 'admin.commodities';
    }
}
