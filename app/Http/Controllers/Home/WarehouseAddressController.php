<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Warehouse;
use Illuminate\Http\Request;

class WarehouseAddressController extends BaseController
{
    public function index()
    {
        $addresses = Warehouse::orderBy('id')->get();

        return $this->response($addresses);
    }

    public function setDefaultAddress(Request $request, $id)
    {
        if (Warehouse::isDisable($id)) {
            throw new LogicException(Helper::trans('home.warehouse-address.set-default-address.cannot-switch-to-disabled'));
        }

        // 看是否是子账号，如果是则单独设置子账号的默认仓库 #2444
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        if ($emplyeeToken = \Auth::guard('web')->getPayload()['employee_token']) {
            /**
            * @psalm-suppress UndefinedInterfaceMethod
            */
            $employeeUser = \Auth::guard('user_employee')->setToken($emplyeeToken)->user();
            $employeeUser->update(['default_warehouse' => $id]);
        } else {
            \Auth::user()->update(['default_warehouse' => $id]);
        }

        return $this->response();
    }
}
