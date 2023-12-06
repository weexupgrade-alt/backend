<?php

namespace App\Console\Commands\Ones\Temp;

use App\Warehouse;
use Illuminate\Console\Command;

class TempHandleWarehouseGmtOffset extends Command
{
    protected $signature = 'ones:temp:temp-handle-warehouse-gmt-offset';

    protected $description = '修改现有仓库 gmt_offset 字段';

    public $warehouseUtcList = [
        '1' => 'America/Chicago', // -6
        '2' => 'America/Los_Angeles',  // -8
        '3' => 'America/New_York', // -5
        '4' => 'America/New_York', // -5
        '5' => 'Europe/Berlin',
        '6' => 'Europe/London',
        '7' => 'America/Chicago',
        '8' => 'America/New_York',
        '9' => 'America/Edmonton',
        '10' => 'America/Los_Angeles',
        '11' => 'America/Chicago', // -6
        '12' => 'America/Toronto',
        '421128421612064768' => 'America/Los_Angeles',
        '430209440315215872' => 'America/Chicago',
    ];

    public function handle(): void
    {
        $warehouseList = Warehouse::all();
        foreach ($warehouseList as $warehouse) {
            $warehouseId = $warehouse->id;
            $gmtOffset = !empty($this->warehouseUtcList[$warehouseId]) ? $this->warehouseUtcList[$warehouseId] : 'Etc/GMT+6';
            $warehouse->gmt_offset = $gmtOffset;
            $warehouse->save();
            $this->info('仓库id: ' . $warehouseId . ' gmt_offset: ' . $gmtOffset . '；修改成功');
        }

        $this->info('修改完成');
    }
}
