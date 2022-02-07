<?php

namespace App\Console\Commands\Charge20_Recover;

use App\InventoryLog;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecoverPutOnAtCommand extends Command
{
    protected $signature = 'recover:put-on-at {--before="2021-11-26 12:03:18"}';

    protected $description = '从出入库日志中还原商品的上架时间';

    // 还原算法： https://github.com/zipto/backend-app/issues/240#issuecomment-1020086843
    public function handle()
    {
        $before = $this->option("before");

        // 1,读取所有的仓库
        $warehouses = Warehouse::all();
        foreach ($warehouses as $warehouse){
            // 2,读取该仓库下所有有出入库记录的商品
            $commodityIds = DB::table('inventory_logs')->select("commodityId")->distinct('commodityId')
                ->where('warehouse_id', $warehouse->id)
                ->where('created_at', '<=', $before)
                ->get()->pluck("commodityId")->toArray();

            //3，遍历每个商品，读出其在该仓库的出入库记录，
            foreach ($commodityIds as $commodityId){
                Helper::retrospect($commodityId, $warehouse->id, $before);
            }
        }
    }
}
