<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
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
            throw new LogicException("不能切换到已禁用仓库");
        }
        \Auth::user()->update(['default_warehouse' => $id]);

        return $this->response();
    }
}
