<?php

namespace App\Console\Commands;

use App\InventoryLog;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Inventory\WarehouseManager;
use Illuminate\Console\Command;

class RestoreCommodityCommand extends Command
{
    protected $signature = 'restore:commodity';

    protected $description = '还原大转小小包的上架过程';

    public function handle()
    {
        //TODO 本脚本已失效

        $datas = [
            [ //93475
                'commodity_id' => 128309,
                'warehouse_id' => 2,
                'count' => 1,
                'put_on_at' => '2021-08-24 10:08:43'
            ],
            [ //93473
                'commodity_id' => 127423,
                'warehouse_id' => 2,
                'count' => 3,
                'put_on_at' => '2021-08-24 10:08:42'
            ],
            [ //93473
                'commodity_id' => 127423,
                'warehouse_id' => 2,
                'count' => 4,
                'put_on_at' => '2021-08-24 10:08:42'
            ],
            [ //93474
                'commodity_id' => 126017,
                'warehouse_id' => 2,
                'count' => 1,
                'put_on_at' => '2021-08-24 10:08:42'
            ],
            [ // 93472
                'commodity_id' => 128370,
                'warehouse_id' => 2,
                'count' => 1,
                'put_on_at' => '2021-09-28 23:57:15'
            ],
            [ // 98087
                'commodity_id' => 129215,
                'warehouse_id' => 2,
                'count' => 5,
                'put_on_at' => '2021-11-17 08:54:59'
            ],
            [ // 98087
                'commodity_id' => 129215,
                'warehouse_id' => 2,
                'count' => 5,
                'put_on_at' => '2021-11-17 08:54:59'
            ],[ // 98087
                'commodity_id' => 129215,
                'warehouse_id' => 2,
                'count' => 5,
                'put_on_at' => '2021-11-17 08:54:59'
            ],
        ];


        foreach ($datas as $data){
            \DB::transaction(function () use ($data) {
                $this->warehouseManager = new WarehouseManager();
                $res2 = $this->warehouseManager->putAway(
                    $data['commodity_id'],
                    $data['warehouse_id'],
                    $data['count'],
                    InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,
                    null,
                    $data['put_on_at']
                );
                var_dump($res2);
            });
        }
    }
}
