<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use App\Services\GoogleGeoService;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        $user = \Auth::user();
        if (!$user->can_use_truck_service) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-truck-service"), 422);
        }
        return $this->response(compact('user'));
    }

    public function piers()
    {
        return $this->response(array_keys(config('truck_dock_pier')));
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
