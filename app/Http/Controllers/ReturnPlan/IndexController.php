<?php

namespace App\Http\Controllers\ReturnPlan;

use App\WarehouseStorageHistory;
use App\Services\Logic\Common\UserIndexLogic;
use Carbon\Carbon;
use App\Http\Controllers\Controller;

class IndexController extends Controller
{
    public function index()
    {
        $user = \Auth::user();

        if (!$user->can_use_return_plan) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-inventory-transfer-service"), 422);
        }

        $messages = UserindexLogic::getReturnPlanInfo($user)['messages'];

        return $this->response([
            'meta' => compact('user', 'messages')
        ]);
    }

}
