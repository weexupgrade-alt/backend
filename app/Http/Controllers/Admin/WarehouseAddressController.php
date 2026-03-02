<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\WarehouseAddressController\EditRequest;
use App\Http\Requests\Admin\WarehouseAddressController\SetDefaultAddressRequest;
use App\Http\Requests\Admin\WarehouseAddressController\UpdateRequest;
use App\Services\Global\Warehouse\FeatureControlService;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class WarehouseAddressController extends BaseController
{
    public function index()
    {
        $addresses = Warehouse::orderBy('id')->get();

        // 遍历每个仓库，确保 feature_config 有完整的默认值
        $addresses->each(function ($warehouse) {
            $defaultConfig = [
                FeatureControlService::FEATURE_INBOUND_CREATE  => true,
                FeatureControlService::FEATURE_OUTBOUND_CREATE => [
                    'outbound_order' => true,
                    'customer_label' => true,
                    'bill_to_third'  => true,
                    'transfer'       => true,
                ],
                FeatureControlService::FEATURE_RETURN_CREATE   => true,
            ];
            $currentConfig = [];
            $warehouse->feature_config = array_replace_recursive($defaultConfig, $currentConfig);
        });

        return $this->response($addresses);
    }

    public function edit($id, EditRequest $request)
    {
        $address = Warehouse::find($id);

        $defaultConfig = [
            FeatureControlService::FEATURE_INBOUND_CREATE => true,
            FeatureControlService::FEATURE_OUTBOUND_CREATE => [
                'outbound_order' => true,
                'customer_label' => true,
                'bill_to_third' => true,
                'transfer' => true,
            ],
            FeatureControlService::FEATURE_RETURN_CREATE => true,
        ];

        $currentConfig = $address->feature_config ?? [];

        if (!is_array($currentConfig)) {
            $currentConfig = [];
        }

        $address->feature_config = array_replace_recursive($defaultConfig, $currentConfig);

        return $this->response($address);
    }


    public function update(UpdateRequest $request, $id)
    {
        $data = $request->only(['phone', 'postal_code', 'state', 'city', 'street1', 'street2', 'contact_name', 'code', 'active','has_truck_service', 'currency', 'gmt_offset','has_robot_service', 'has_hybrid_picking', 'feature_config']);

        // 这里要额外判断一下，如果currency 币种字段已经存在，那么则不进行修改
        $warehouse = Warehouse::query()->find($id);
        if (!empty($warehouse->getAttributes()['currency'])) {
            unset($data['currency']);
        }

        // 处理 feature_config 默认值
        if (isset($data['feature_config'])) {
            $defaultConfig = [
                FeatureControlService::FEATURE_INBOUND_CREATE => true,
                FeatureControlService::FEATURE_OUTBOUND_CREATE => [
                    'outbound_order' => true,
                    'customer_label' => true,
                    'bill_to_third' => true,
                    'transfer' => true,
                ],
                FeatureControlService::FEATURE_RETURN_CREATE => true,
            ];
            $currentConfig = $data['feature_config'];
            if (!is_array($data['feature_config'])) {
                $currentConfig = [];
            }
            // 递归合并默认值，确保未传的字段使用默认值
            $data['feature_config'] = array_replace_recursive($defaultConfig, $currentConfig);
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
