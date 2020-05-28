<?php

namespace App\Http\Controllers\Home;

use App\Warehouse;
use Illuminate\Http\Request;

class WarehouseAddressController extends BaseController
{
    public function index()
    {
        $addresses = Warehouse::orderBy('id')->get();

        return $this->response(compact('addresses'));
    }

    public function setDefaultAddress(Request $request, $id)
    {
        \Auth::user()->update(['default_warehouse' => $id]);

        return $this->response();
    }
}
