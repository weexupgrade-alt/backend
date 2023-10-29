<?php

namespace App\Console\Commands\Ones\Warehouse3\Check;

use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Console\Command;

class CheckStackStorageCreateExits extends Command
{
    protected $signature = 'ones:warehouse3:check:stack-storage-create-exits';

    protected $description = '储位3.0上线后，检查2万个空闲密集储位是否创建';

    public function handle()
    {
        $this->info('储位3.0上线后，检查2万个空闲密集储位是否创建');
        $warehouses = Warehouse::all();
        foreach ($warehouses as $warehouse) {
            $this->line('=================');
            $this->line('开始检查仓库：' . $warehouse->id);
            // 1. 检查每个仓库是否有2万个流通区，
            // 查看流通区储位是否有2万个
            $rackCount = WarehousesStorage::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('storage_area', Warehouse::AREA_RACK)
                ->count();
            if ($rackCount == 20000) {
                $this->info('仓库：' . $warehouse->id . '，流通区储位数量正常');
            } else {
                $this->error('仓库：' . $warehouse->id . ', 异常！！流通区储位有：' . $rackCount . ' 个');
            }
            $this->line('---------');

            // 查询循环的这个仓库，是否有2万个空闲的密集区储位
            $stackCount = WarehousesStorage::query()
                ->whereNull('commodity_id')
                ->where('warehouse_id', $warehouse->id)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->count();
            if ($stackCount == 20000) {
                $this->info('仓库：' . $warehouse->id . '，密集区空闲储位数量正常');
            } else {
                $this->error('仓库：' . $warehouse->id . ', 异常！！密集区储位有：' . $stackCount . ' 个');
            }
            echo PHP_EOL;
        }
        $this->info('检测完毕');
    }
}
