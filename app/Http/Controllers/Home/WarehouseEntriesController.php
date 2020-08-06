<?php

namespace App\Http\Controllers\Home;

class WarehouseEntriesController extends BaseController
{
    use \App\Http\Controllers\Traits\WarehouseEntriesController;

    protected function getResourceQuery()
    {
        return $this->getResourceModel()->query()->where('user_id', \Auth::user()->id);
    }

    protected function getCommodities()
    {
        return \Auth::user()->commodities()->withoutDisabled()->get();
    }
}
