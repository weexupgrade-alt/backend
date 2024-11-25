<?php

namespace App\Console\Commands\Ones\ClearDataCommand;

use App\DataScopePermission;
use App\Helper;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UpdateWarehouseStorageData extends Command
{
    protected $signature = 'ones:clear-data-command:update-warehouse-storage-data';

    protected $description = '修改模型命名空间后需要对表里存储的记录行同时修改';

    public function handle()
    {
        DB::statement('SET statement_timeout = 0;');
        $monthChargeDetailModelList = [
            'App\StorageHistory' => 'App\WarehouseStorageHistory',
            'App\WarehousesPutCommodityBatch' => 'App\PutawayWarehouseCommodityBatch',
            'App\WarehousesStorageCommodity' => 'App\WarehouseStorageBoxCommodity',
            'App\WarehouseEntry' => 'App\InboundOrder',
        ];

        //从这时间来开始。24年以前以上模型的数据都是无
        $startTime = Carbon::parse("2024-01-01 00:00:00");
        //按月来修改
        while (true) {
            if ($startTime->unix() > Carbon::now()->unix()) {
                break;
            }
            $tmpTime = clone $startTime;
            $nextTime = $tmpTime->addMonths(1);
            $formatTime = $startTime->format('Y-m-d H:i:s') . '-' . $nextTime->format('Y-m-d H:i:s');
            foreach ($monthChargeDetailModelList as $modelName => $toModelName) {
                // 修改 charge_detail
                $query = DB::table('charge_details')
                    ->where("paid_at", '>=', $startTime)
                    ->where('paid_at', '<', $nextTime)
                    ->where('chargeable_type', $modelName);

                $olcCount = $query->count();
                $this->info('开始处理：charge_detail ' . $formatTime . ' for ' . $modelName.' count='.$olcCount);
                $this->info('准备批量修改 charge_detail ' . $formatTime . ' 表，将其中的 ' . $modelName . ' 修改为：' . $toModelName);
                $query->update([
                    'chargeable_type' => $toModelName
                ]);
                $newCount = $query->count();
                //$this->info($query->toSql().'|'.json_encode($query->getBindings()));
                $this->info('charge_detail ' . $formatTime . ' 表修改完毕 count='.$newCount);
                $this->info("----------------------");
            }

            $startTime = $startTime->addMonths(1);
        }
    }
}
