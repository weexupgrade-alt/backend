<?php

namespace App\Console\Commands\Charge20_2;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Helper;
use App\InventoryLog;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use stdClass;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 大宗头程上架测试脚本
 */
class ReturnPlanEntryTestCommand extends Command
{
    protected $signature = 'test_2:2_4-bulk-return-entry {--count=10} {--start=61} {--end=80}';

    protected $description = '测试退仓上架';

    public function handle()
    {
        $count = $this->option("count");
        $start = $this->option("start");
        $end = $this->option("end");

        $commodities = BulkCommodity::where('SKU', 'like', 'XSTORAGE_20_BULK_TEST_2022-01-22' . '%')
            ->get()->filter(function ($commodity) use ($start, $end){
                 $arr = explode("_", $commodity->SKU);
                 return Arr::last($arr) >= $start && Arr::last($arr) <= $end;
            });

        foreach ($commodities as $commodity){
            // 1,先创建 entry
            $entry = factory(ReturnPlanEntry::class)->create([
                'user_id' => $commodity->user_id,
                'warehouse_id' => 1,
            ]);

            // 2, 创建 box
            $box = factory(ReturnPlanEntryBox::class)->create([
                'entry_id' => $entry->id,
                'container_id' => null,
            ]);


            // 3, 创建 boxitem
            $item = factory(ReturnPlanEntryBoxItem::class)->create([
                'count' => $count,
                'mounted_count' => $count,
                'commodity_id' => $commodity->id,
                'box_id' => $box->id
            ]);

            // 4,上架
            try {
                $warehouseBox = BulkWarehouseBox::build(
                    [
                        [
                            "barcode" => $commodity->barCode,
                            "count" => $count,
                            "height" =>  $commodity->height,
                            "length" =>  $commodity->length,
                            "width" =>  $commodity->width,
                            "weight" =>  $commodity->weight,
                        ]
                    ],
                    BulkCommodity::currentWarehouse(),
                    BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
                    $box->trackingNumber,
                    [],
                    $entry->is_truck
                );

                $container = new stdClass();
                \DB::transaction(function () use (&$container, $box, $warehouseBox) {
                    $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
                    $manager->doInventory();
                    $container = $manager->result;

                    $box->performCheck($container->id);
                    $box->entry->charge();
                });
                $time = Carbon::now()->toDateTimeString();
                $log = "退仓上架 entryId: {$entry->entryId},上架商品: {$commodity->SKU} , 上架时间: {$time}, 上架储位: {$container->container_id}, 上架数量: {$count}";
                Helper::writeLog('charge-20-test-log', $log);
            } catch (\Exception $exception) {
                dd($exception);
                Helper::writeLog('bulk-warehouse-entry-test-error', $exception->getFile() . ':' . $exception->getLine() . ':' . $exception->getMessage());
            }

        }
    }
}
