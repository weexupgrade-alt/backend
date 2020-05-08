<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/10/22
 * Time: 下午3:15
 */

namespace App\Http\Controllers\Home;

use App\Http\Controllers\Home\BaseController;
use App\Services\ERP\MaBangService;
use Illuminate\Http\Request;
use App\Commodity;
use App\OutboundOrder;
use App\OrderAddress;
use App\OrderItem;
use App\Helper;
use DB;

class MaBangController extends BaseController
{
    protected $mabangService;

    public function __construct()
    {
        $this->mabangService = new MaBangService();
    }


    public function mabangAccount()
    {
        return view('home.settings.mabang-account-authorize');
    }

    public function mabangAuthorize(Request $request)
    {
        $accountId = $request->get('mabang_account_id');
        if (!$accountId) {
            Helper::flashMessage('请输入马帮企业ID');
            return back();
        }
        $user = \Auth::user();
        $res = $this->mabangService->Authorize($user, $accountId);
        $res = json_decode($res);

        if ($res->code == 10001) {
            header('Location:' . $res->data->url);
        } else {
            Helper::flashMessage('授权失败');
            return back();
        }
    }

    /**
     *  获取商品信息
     *
     * @return void
     */
    public function getProductionInfo()
    {
        $user = \Auth::user();
        $res = $this->mabangService->getProductInfo($user, 1);
        print_r($res);
        exit;
    }

    public function sendHwcProduct(Request $request)
    {
        $user = \Auth::user();
        $commodites = Commodity::where('user_id', $user->id)->get();
        $this->mabangService->sendHwcProduct($user, $commodites);
    }

    /**
     * 同步订单信息至erp
     *
     * @param Request $request
     * @return void
     */
    public function translationOrderInfo(Request $request)
    {
        $user = \Auth::user();
        $orders = OutboundOrder::where('user_id', $user->id)->where('state', OutboundOrder::STATE_FINISHED)->get();
        $items = [];
        foreach ($orders as $item) {
            if (isset($item->price_table['sum'])) {
                $row['orderId'] = 8691916;
                $row['trackNumber'] = $item->tracking_no;
                $row['orderWeight'] = round($item->actual_weight, 2);
                $row['shippingCost'] = sprintf("%.2f", $item->price_table['sum']);
                $row['isDeliverGoods'] = 1;
                $items[] = $row;
            }
            break;
        }

        $res = $this->mabangService->translationOrderInfo($user, $items);
    }
}
