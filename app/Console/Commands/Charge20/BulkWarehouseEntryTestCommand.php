<?php

namespace App\Console\Commands\Charge20;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\Commodity;
use App\Helper;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 大宗头程上架测试脚本
 */
class BulkWarehouseEntryTestCommand extends Command
{
    protected $signature = 'test:bulk-warehouse-entry';

    protected $description = '测试大宗头程上架';


    public function handle()
    {
        //获取测试大宗商品

        $commodities = BulkCommodity::where('SKU', 'like', 'STORAGE_20_BULK_TEST_' . '%')->get();

        foreach ($commodities  as $commodity) {

            $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
                'user_id' => 81001,
                'warehouse_id' => $commodity->warehouse_id,
                'entry_type' => 'express',
                'is_official_shipper' => false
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
                'mounted_count' => 10
            ]);

            try {
                $containerStandard = null;
                $boxItems = [
                    [
                        'id' => $WarehouseEntryBoxItem->id,
                        'count' => 10,
                        'commodity_id' => $commodity->id,
                        'box_id' => $warehouseEntryBox->id
                    ]
                ];

                $res = $warehouseEntry->runCharge([$boxItems, $containerStandard, false, 0, false]);

                $res = current($res);
                $time = Carbon::now()->toDateTimeString();
                $log = "entryId: {$warehouseEntry->entryId}, 上架时间: {$time}, 上架储位: {$res->container_id}, 上架数量: 10";
                Helper::writeLog('bulk-warehouse-entry-test', $log);
            } catch (\Exception $exception) {
                Helper::writeLog('bulk-warehouse-entry-test-error', $exception->getFile() . ':' . $exception->getLine() . ':' . $exception->getMessage());
            }
        }
    }
}
