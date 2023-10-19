<?php

namespace App\Console\Commands\Ones\Warehouse3\RollBack;

use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Console\Command;

class RollBackStackStorage extends Command
{
    protected $signature = 'ones:warehouse3:roll-back-stack-storage';

    protected $description = '储位3.0上线后，回滚脚本，删除新增加的每个仓库2w个密集区储位';

    public function handle()
    {
        $this->line('回滚脚本，删除新增加的每个仓库2w个密集区储位');

        $count = Warehouse::query()->count();
        $bar = $this->output->createProgressBar($count);

        $warehouses = Warehouse::all();
        foreach ($warehouses as $warehouse) {
            $this->line('正在回滚仓库：' . $warehouse->id);
            // 这里有空的话， 看下是否在删除之前做一个备份机制，避免最危险情况给流通区储位删了
            WarehousesStorage::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->delete();
            $bar->advance();
        }
        $bar->finish();
        $this->info('回滚完毕');
    }
}
