<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Services\ExcelWriter\ScanStorageCountDiffWriter;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class bk_SaveTotalMountedCount extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mountedCount:SaveTotalMountedCount';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'SaveTotalMountedCount';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $data = Redis::hgetall(ScanStorageCountDiff::KEY_RESULT);
        ksort($data);
        $warehouses = Warehouse::query()->get();

        // 先对BulkCommodityWarehouse扫描一遍，看有没有缺失或不正常的
        $this->comment('START SCAN BulkCommodityWarehouse. ');

        //$commodityWarehouseList = [];
        $decodedData = [];
        foreach ($data as $k => $v) {
            $item = json_decode($v, true);

           //$commodityWarehouseList[$item['commodityId']] = [];
            foreach ($warehouses as $_w) {
                $commodityWarehouse = BulkCommodityWarehouse::query()
                    ->where('commodity_id', $item['commodityId'])
                    ->where('warehouse_id', $_w->id)
                    ->get();
                if ($commodityWarehouse->count() > 1) {
                    throw new \Exception('commodityWarehouse greater than 1. |'.'warehouseId='.$_w->id.'|'.json_encode($item));
                }
                if ($commodityWarehouse->count() < 1) {
                    throw new \Exception('commodityWarehouse less than 1. |'.'warehouseId='.$_w->id.'|'.json_encode($item));
                }
                //$commodityWarehouseList[$item['commodityId']][$_w->code] = $commodityWarehouse;
                if ($item['warehouses'][$_w->code]['storage_count'] !== $item['warehouses'][$_w->code]['mounted_count']) {
                    $item['warehouses'][$_w->code]['commodityWarehouse'] = $commodityWarehouse;
                }
            }
            $decodedData[$k] = $item;
        }

        // 保存total_mounted_count
        $this->comment('START SAVE BulkCommodityWarehouse. ');

        $savedCount = 0;
        foreach ($decodedData as $v) {
            foreach ($warehouses as $_w) {
                if (!isset($item['warehouses'][$_w->code]['commodityWarehouse'])) {
                    continue;
                }
                $totalMountedCount = $item['warehouses'][$_w->code]['mounted_count'];
                $item['warehouses'][$_w->code]['commodityWarehouse']->total_mounted_count = $totalMountedCount;
                $item['warehouses'][$_w->code]['commodityWarehouse']->save();
                Helper::writeLog(ScanStorageCountDiff::LOG, 'SAVED TOTAL_MOUNTED_COUNT:'.json_encode($item));
                $this->comment('SAVED '.$item['commoditySku'].' | '.$_w->code.' | '.$totalMountedCount);
                $savedCount++;
            }
        }

        $this->comment('DONE. |'.$savedCount);
    }
}
