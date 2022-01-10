<?php

namespace App\Console\Commands\Charge20;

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
 * 小包头程上架测试脚本
 */
class WarehouseEntryTestCommand extends Command
{
    protected $signature = 'test:4-warehouse-entry {--count=10}';

    protected $description = '测试小包头程上架';


    public function handle()
    {
        $count = $this->option("count");
        //获取测试小包商品

        $commodities = Commodity::where('SKU', 'like', 'STORAGE_20_NEW_TEST_2022-01-09' . '%')->get();
        foreach ($commodities  as $commodity) {

            $warehouseEntry = factory(WarehouseEntry::class)->create([
                'user_id' => 81001,
                'warehouse_id' => $commodity->warehouse_id,
            ]);

            $warehouseEntry->state = 'on_shelves';
            $warehouseEntry->save();

            $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
                'entry_id' => $warehouseEntry->id
            ]);

            $WarehouseEntryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
                'commodity_id' => $commodity->id,
                'box_id' => $warehouseEntryBox->id,
                'mounted_count' => $count
            ]);

            try {
                $containerStandard = null;
                $params = [
                    [
                        'id' => $commodity->id,
                        'count' => $count,
                        'unqualified_count' => 0,
                        'boxid' => $warehouseEntryBox->id
                    ]
                ];

                $res = $warehouseEntry->runCharge([$params, $containerStandard]);

                $res = current($res);
                $time = Carbon::now()->toDateTimeString();
                $log = "小包头程, entryId: {$warehouseEntry->entryId}, 上架商品: {$commodity->SKU} ,上架时间: {$time}, 上架储位: {$res['rack']['container_id']}, 上架数量: {$res['rack']['fitting_count']}";
                Helper::writeLog('charge-20-test-log', $log);
            } catch (\Exception $exception) {
                Helper::writeLog('warehouse-entry-test-error', $exception->getFile() . ':' . $exception->getLine() . ':' . $exception->getMessage());
            }
        }
    }
}
