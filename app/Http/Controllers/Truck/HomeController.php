<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use App\Models\TruckQueryOrder;
use App\Services\GoogleGeoService;
use App\User;
use App\Warehouse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        /** @var User $user */
        $user = \Auth::user();
        if (!$user->can_use_truck_service) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-truck-service"), 422);
        }
        // 在这里判断，如果用户的钱包币种不是美元，
        // 则不能继续访问
        $currency = $user->getDefaultWarehouseCurrency();
        if (!$currency || $currency != Warehouse::CURRENCY_USD) {
            return $this->response(['redirect' => 'user.dashboard'], __("not_usd_wallet_not_use"), 422);
        }
        return $this->response(compact('user'));
    }

    public function piers(Request $request)
    {
        $queryId = $request->get('queryId');
        $res = array_keys(config('truck_dock_pier'));
        if ($queryId) {
            $query = TruckQueryOrder::find($queryId);
            if ($query && isset($query['dock'])) {
                $res[] = $query['dock'];
            }
        }
        return $this->response($res);
    }

    public function getPostalCode(Request $request)
    {
        $code = $request->get('postal_code');
        $res = [];
        if (!empty($code)) {
            $res = GoogleGeoService::getPostalCode($code);
        }
        return $this->response($res);
    }
}
