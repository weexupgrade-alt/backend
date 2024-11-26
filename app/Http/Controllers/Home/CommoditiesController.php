<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\MessageHelper;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommoditiesController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;
}
