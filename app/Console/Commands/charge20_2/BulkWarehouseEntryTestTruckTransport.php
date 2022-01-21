<?php

namespace App\Console\Commands\Charge20_2;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

/**
 * Class BulkWarehouseEntryTestTruckTransport
 * @package App\Console\Commands
 * 大宗头程上架测试脚本
 */
class BulkWarehouseEntryTestTruckTransport extends Command
{
    protected $signature = 'test_2:2_3-bulk-warehouse-entry-truck-transport {--count=10} {--start=41} {--end=60}';

    protected $description = '测试大宗卡车批次头程上架，转运';


    public function handle()
    {

        $count = $this->option("count");
        $start = $this->option("start");
        $end = $this->option("end");

        //获取测试大宗商品
        $commodities = BulkCommodity::where('SKU', 'like', 'XSTORAGE_20_BULK_TEST_2022-01-22' . '%')
            ->get()->filter(function ($commodity) use ($start,$end){
                 $arr = explode("_", $commodity->SKU);
                 return Arr::last($arr) >= $start && Arr::last($arr) <= $end;
            });


        foreach ($commodities  as $commodity) {

            $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
                'user_id' => $commodity->user_id,
                'warehouse_id' => $commodity->warehouse_id,
                'entry_type' => 'express',
                'is_official_shipper' => false,
                'boxes_count' => 1,
                'state' => 'shipping',
                'is_truck' => true,
                'is_transport' => true,
            ]);

            $warehouseEntry->state = 'shipping';
            $warehouseEntry->save();


            $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
                'entry_id' => $warehouseEntry->id,
                'boxId' => 1,
            ]);

            $WarehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
                'commodity_id' => $commodity->id,
                'box_id' => $warehouseEntryBox->id,
                'mounted_count' => 0,
                'count' => $count,
            ]);

            try {
                $containerStandard = null;
                $boxItems = [
                    [
                        'id' => $WarehouseEntryBoxItem->id,
                        'count' => $count,
                        'commodity_id' => $commodity->id,
                        'box_id' => $warehouseEntryBox->id
                    ]
                ];

                \App\Helper::writeLog("hello", "boxItems : ".json_encode($boxItems));


            $res = $warehouseEntry->runCharge([$boxItems, $containerStandard, true, 1, true]);

                $res = current($res);
                $time = Carbon::now()->toDateTimeString();
                $log = "大宗头程 entryId: {$warehouseEntry->entryId},上架商品: {$commodity->SKU} , 上架时间: {$time}, 上架储位: {$res->container_id}, 上架数量: {$count}";
                Helper::writeLog('charge-20-test-log', $log);
            } catch (\Exception $exception) {
                dd($exception);
                Helper::writeLog('bulk-warehouse-entry-test-error', $exception->getFile() . ':' . $exception->getLine() . ':' . $exception->getMessage());
            }
        }
    }
}
