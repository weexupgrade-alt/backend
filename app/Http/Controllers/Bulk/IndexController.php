<?php

namespace App\Http\Controllers\Bulk;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class IndexController extends Controller
{

    /**
     * @return \Illuminate\Http\JsonResponse
     * @deprecated 这个接口只是返回用户信息，系统已经有类似接口了。
     * 和前端沟通后，目前先保留，最后再去掉
     */
    public function index()
    {
        $user = \Auth::user();

        if (!$user->can_use_bulk_service) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-bulk-service"), 422);
        }

        return $this->response([
            'user' => $user
        ]);
    }

}
