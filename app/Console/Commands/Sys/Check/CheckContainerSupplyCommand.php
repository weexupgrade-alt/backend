<?php

namespace App\Console\Commands\Sys\Check;

use App\Commodity;
use App\Helper;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class CheckContainerSupplyCommand extends Command
{
    protected $signature = 'check:container-supply';

    protected $description = '检查流通区储位是否在24小时内有补货';//@codingStandardsIgnoreLine

    public function handle(): void
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        Helper::writeLog('check-container-supply', "开始检测流通区储位是否在24小时内有补货");//@codingStandardsIgnoreLine
        $hgetall = Redis::hgetall(Commodity::CONTAINER_SUPPLY_KEY);
        $data = [];
        foreach ($hgetall as $key => $timestamp) {
            list($commodityId, $warehouseId) = explode("-", $key);
            $existRack = WarehouseStorage::query()
                ->where('commodity_id', $commodityId)
                ->where('warehouse_id', $warehouseId)
                ->where('storage_area', Warehouse::AREA_RACK)
                ->exists();
            if (!$existRack) { //如果储位被释放了，跳过
                Redis::hdel(Commodity::CONTAINER_SUPPLY_KEY, $key);
                continue;
            }

            $commodity = Commodity::query()->find($commodityId);
            $data[] = [
                'timestamp' => $timestamp,
                'barcode' => $commodity->barCode,
                'warehouse' => $warehouseId,
            ];
        }

        // 按时间戳排序，最早的在前面
        usort($data, function ($a, $b) {
            return $a['timestamp'] - $b['timestamp'];
        });
        // 只推送最早的30 条， 避免消息过长
        $data = array_slice($data, 0, 30);

        if (!empty($data)) {
            $messages = [];
            foreach ($data as $item) {
                $hours = Carbon::createFromTimestamp($item['timestamp'])->diffInHours();
                $message = "商品{$item['barcode']} 在仓库 {$item['warehouse']} 自从转密集区发货后，已经有 {$hours} 小时还没有补货";//@codingStandardsIgnoreLine
                $messages[] = $message;
                Helper::writeLog('check-container-supply', $messages);
            }
            Feishu::sendNotifyText(implode("\n", $messages));
        }
    }
}
