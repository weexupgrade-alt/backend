<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\WarehouseAddressController\EditRequest;
use App\Http\Requests\Admin\WarehouseAddressController\SetDefaultAddressRequest;
use App\Http\Requests\Admin\WarehouseAddressController\UpdateRequest;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class WarehouseAddressController extends BaseController
{
    public function index()
    {
        $addresses = Warehouse::orderBy('id')->get();

        return $this->response($addresses);
    }

    public function edit($id, EditRequest $request)
    {
        $address = Warehouse::find($id);

        return $this->response($address);
    }


    public function update(UpdateRequest $request, $id)
    {
        $data = $request->only(['phone', 'postal_code', 'state', 'city', 'street1', 'street2', 'contact_name', 'code', 'active','has_truck_service', 'currency', 'gmt_offset','has_robot_service', 'has_hybrid_picking']);

        // 这里要额外判断一下，如果currency 币种字段已经存在，那么则不进行修改
        $warehouse = Warehouse::query()->find($id);
        if (!empty($warehouse->getAttributes()['currency'])) {
            unset($data['currency']);
        }

        Warehouse::find($id)->update($data);

        return $this->response(['redirect' => url('admin.warehouse-address.index')]);
    }

    public function setDefaultAddress(SetDefaultAddressRequest $request, $id)
    {
        $user = Auth::guard('admin')->user();
        if ($user && $user instanceof AdminUser) {
            $user->update(['default_warehouse' => $id]);
        } else {
            throw new LogicException(Helper::trans('warehouse-address.set-default-address.admin-not-exist'));
        }

        return $this->response();
    }
}
