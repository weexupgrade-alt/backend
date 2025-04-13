<?php

namespace App\Http\Controllers\ReturnPlan;

use App\Http\Controllers\Controller;
use App\Services\Business\Statistics\UserIndexLogic;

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
