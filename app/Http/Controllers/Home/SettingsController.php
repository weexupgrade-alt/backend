<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SettingsController extends BaseController
{
    /**
     * @desc 获取参数设置
     * @return JsonResponse
     */
    public function index()
    {
        return $this->response(['user' => Auth::user()]);
    }

    /**
     * @desc 保存参数设置
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request)
    {
        $balanceLowerThan = $request->input('balance_lower_than');
        $user = Auth::user();
        $user->balance_lower_than = $balanceLowerThan;
        $user->save();

        return $this->response(['user' => $user]);
    }
}
