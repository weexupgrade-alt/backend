<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AppCodeLogin;
use Illuminate\Support\Facades\Auth;

class MobileAdminController extends Controller
{
    public function getLoginCode()
    {
        /** @var \App\AdminUser $user */
        $user = Auth::guard('admin')->user();
        $appLogin = AppCodeLogin::create(['admin_id' => $user->id]);
        return $this->response(['code' => $appLogin->code]);
    }
}
