<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\WarehouseAddressController\EditRequest;
use App\OrderAddress;
use App\Setting;
use App\Warehouse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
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


    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'phone' => 'required',
            'postal_code' => 'required',
            'state' => 'required',
            'city' => 'required',
            'street1' => 'required',
            'contact_name' => 'required',
            'code' => 'required',
            'active' => 'required',
            'gmt_offset' => 'required',
            'currency' => [
                Rule::in(Warehouse::getCurrencyList()),
            ],
        ], [
            'state.required' => '州必须填写'
        ]);

        $data = $request->only(['phone', 'postal_code', 'state', 'city', 'street1', 'street2', 'contact_name', 'code', 'active','has_truck_service', 'currency', 'gmt_offset','has_robot_service']);

        // 这里要额外判断一下，如果currency 币种字段已经存在，那么则不进行修改
        $warehouse = Warehouse::query()->find($id);
        if (!empty($warehouse->getAttributes()['currency'])) {
            unset($data['currency']);
        }

        Warehouse::find($id)->update($data);

        return $this->response(['redirect' => url('admin.warehouse-address.index')]);
    }

    public function setDefaultAddress($id)
    {
        if (Warehouse::isDisable($id)) {
            throw new LogicException("不能切换到已禁用仓库");
        }
        $user = Auth::guard('admin')->user();
        if ($user && $user instanceof AdminUser) {
            $user->update(['default_warehouse' => $id]);
        } else {
            throw new LogicException("管理员用户未找到");
        }

        return $this->response();
    }
}
