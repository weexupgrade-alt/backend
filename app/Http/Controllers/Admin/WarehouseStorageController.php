<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\WarehousesStorage\ContainerRequest;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Payment\JoinPaySDK\entity\Request;

class WarehouseStorageController extends BaseController
{
    /**
     * 根据储位id，仓库id，储位区域获取储位信息
     * @param ContainerRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function container(ContainerRequest $request)
    {
        $warehouseId = $request->input('warehouse_id', Commodity::currentWarehouse());
        $containerId = $request->input('container_id', null);
        $storageArea = $request->input('storage_area', null);
        $storageManager = new StorageManager();
        $container = $storageManager->getStorageInfo($containerId, $warehouseId);
        if (empty($container)) {
            return $this->response([], '没有找到对应储位！', 400);
        }
        if ($container->storage_area != $storageArea) {
            return $this->response([], '传入的储位区域和对应储位不一致', 400);
        }
        return $this->response($container);
    }
}
