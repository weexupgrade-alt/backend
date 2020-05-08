<?php

namespace App\Http\Controllers\ReturnPlan;

use App\Http\Controllers\Bulk\CommoditiesController as BulkCommoditiesController;

class CommoditiesController extends BulkCommoditiesController
{
    public function __construct()
    {
        parent::__construct();
        view()->share('menu', config('return_menu'));
        view()->share('modelName', trans('models.return_commodity'));
    }

    protected function routeNameSpace()
    {
        return 'return-plan.commodities';
    }
}
