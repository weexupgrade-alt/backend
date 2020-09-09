<?php

namespace App\Http\Controllers;

use App\Helper;
use App\User;
use App\Services\ERP\MaBangService;
use App\Commodity;
use App\OutboundOrder;
use App\OrderAddress;
use App\OrderItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use DB;

class MabangController extends Controller
{
    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Http\Response
     */
    public function mabangAuthorizeCallBack(Request $request)
    {
        $url = Helper::frontendUrl();
        $res = $request->get('data', '');

        if ($res) {
            $data = json_decode($res);
            $user = User::where('erp_name', User::ERP_MABANG)->where('erp_account_id', $data->tCompanyId)->first();
            $user->erp_access_token = $data->accessToken;
            $user->save();
            $message = '授权成功';
        } else {
            $message = '授权失败';
        }

        return redirect()->to($url . route('home.account.personal-tokens', ['message' => $message], false));
    }
}
