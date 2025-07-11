<?php

namespace App\Http\Controllers\Api\Temu;

use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Warehouse;
use Throwable;

class WarehousesController extends TemuController
{
    public function test()
    {
        // https://github.com/firebase/php-jwt
    }


    /**
     * @desc 8.1 仓库信息查询接口
     * @return array
     */
    public function warehouseList(): array
    {
        try {
            // 查询可用仓库列表
            $warehouses = Warehouse::getActiveWarehouses()
                ->whereIn('id', TemuTools::getConfigWarehouseIds())
                ->map(fn ($warehouse) => [
                    'cwWarehouseCode' => $warehouse->code,
                    'cwWarehouseName' => $warehouse->code,
                    'cwWarehouseRegionCode' => $warehouse->country,
                    'cwWarehouseStateName' => $warehouse->state,
                    'cwWarehouseCityName' => $warehouse->city,
                    'cwWarehouseDistrict' => $warehouse->street1,
                    'cwWarehousePostCode' => $warehouse->postal_code,
                    'cwWarehousePhone' => $warehouse->phone,
                ])
                ->values()
                ->toArray();
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'cwWarehouseInfoList' => $warehouses
                ],
                'serverTime' => time()
            ];
        } catch (Throwable $e) {
            TemuNotify::responseError(self::WAREHOUSE_LIST_ERROR['msg'] . ':' . $e->getMessage(), $e);
            return [
                'success' => false,
                'errorCode' => self::WAREHOUSE_LIST_ERROR['code'],
                'errorMsg' => self::WAREHOUSE_LIST_ERROR['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }
}
