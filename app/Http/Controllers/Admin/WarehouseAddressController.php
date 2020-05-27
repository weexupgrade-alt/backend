<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\Helper;
use App\OrderAddress;
use App\Setting;
use App\Warehouse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class WarehouseAddressController extends BaseController
{
    public function index()
    {
        $addresses = Warehouse::orderBy('id')->get();

        return $this->response(compact('addresses'));
    }

    public function edit($id)
    {
        $address = Warehouse::find($id);
        
        return $this->response(compact('address'));
    }


    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'phone' => 'required',
            'postal_code' => 'required',
            'state' => 'required',
            'city' => 'required',
            'street1' => 'required',
            'contact_name' => 'required',
            'code' => 'required'
        ], [
            'state.required' => '州必须填写'
        ]);

        $data = $request->only(['phone', 'postal_code', 'state', 'city', 'street1', 'street2', 'contact_name', 'code']);

        Warehouse::where('id', $id)->update($data);

        return $this->response(['redirect' => url('admin.warehouse-address.index')]);
    }

    public function setDefaultAddress($id)
    {
        \Auth::guard('admin')->user()->update(['default_warehouse' => $id]);

        return $this->response();
    }
}
