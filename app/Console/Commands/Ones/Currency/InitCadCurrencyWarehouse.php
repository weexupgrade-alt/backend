<?php

namespace App\Console\Commands\Ones\Currency;

use App\Warehouse;

class InitCadCurrencyWarehouse extends \Illuminate\Console\Command
{
    protected $signature = 'ones:init-cad-currency-warehouse {--warehouseId=1,2}';

    protected $description = '一次性脚本，加币上线之后初始化仓库币种数据';

    public function handle(): void
    {
        // 首先修改仓库ID
        $warehouseIdStr = $this->option('warehouseId');
        InitCadCurrencyData::message('【仓库修改】开始将仓库币种改为CAD：' . $warehouseIdStr);
        $warehouseIds = explode(',', $warehouseIdStr);

        $warehouses = Warehouse::query()->whereIn('id', $warehouseIds)->get();
        foreach ($warehouses as $warehouse) {
            $warehouse->currency = Warehouse::CURRENCY_CAD;
            $warehouse->save();
            InitCadCurrencyData::message('【仓库修改】' . $warehouse->id . '仓库币种修改完毕');
        }
    }
}
