<?php

namespace App\Http\Controllers\Bulk;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class IndexController extends Controller
{
    public function index()
    {
        $user = \Auth::user();

        if (!$user->can_use_bulk_service) {
            return $this->response([], '未开通大宗服务', 422);
        }

        return $this->response([
            'user' => $user
        ]);
    }

    public function amazonWarehouses()
    {
        return $this->response(config('amazon_warehouses'));
    }
}
