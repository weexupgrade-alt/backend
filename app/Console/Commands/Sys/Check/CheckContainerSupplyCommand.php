<?php

namespace App\Console\Commands\Sys\Check;

use App\Helper;
use App\Services\Notify\Feishu;
use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class CheckContainerSupplyCommand extends Command
{
    protected $signature = 'check:container-supply';

    protected $description = '检查流通区储位是否在24小时内有补货';

    public function handle(): void
    {
        Helper::writeLog('check-container-supply', "开始检测流通区储位是否在24小时内有补货");
        $hgetall = Redis::hgetall("container_supply");
        $msg = [];
        foreach ($hgetall as $key => $timestamp) {
            if (time() > $timestamp) {
                // 删除已经检测过的key
                Redis::hdel("container_supply", [$key]);

                list($commodityId, $warehouseId) = explode("-", $key);
                $existRack = WarehousesStorage::query()
                    ->where('commodity_id', $commodityId)
                    ->where('warehouse_id', $warehouseId)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->exists();
                if (!$existRack) { //如果储位被释放了，跳过
                    continue;
                }
                Helper::writeLog('check-container-supply', "商品 {$commodityId} 在仓库 {$warehouseId} 的流通区储位在24小时内没有补货");
                $msg[] = "商品 {$commodityId} 在仓库 {$warehouseId} 的流通区储位在24小时内没有补货";
            }
        }
        if (count($msg) > 0) {
            Feishu::sendNotifyText(implode("\n", $msg));
        }
    }
}
