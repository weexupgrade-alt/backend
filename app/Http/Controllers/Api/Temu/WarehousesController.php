<?php

namespace App\Http\Controllers\Api\Temu;

use App\Models\TemuSkuMap;
use App\Warehouse;
use Tymon\JWTAuth\JWT;

//use Tymon\JWTAuth\Contracts\Providers\JWT;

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
        // 查询可用仓库列表
        $warehouses = Warehouse::getActiveWarehouses()
            ->map(fn($warehouse) => [
                'cwWarehouseCode' => $warehouse->code,
                'cwWarehouseName' => $warehouse->code,
                'cwWarehouseRegionCode' => $warehouse->country,
                'cwWarehouseStateName' => $warehouse->state,
                'cwWarehouseCityName' => $warehouse->city,
                'cwWarehouseDistrict' => $warehouse->street1,
                'cwWarehousePostCode' => $warehouse->postal_code,
                'cwWarehousePhone' => $warehouse->phone,
            ])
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
    }
}
