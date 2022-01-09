<?php

namespace App\Console\Commands\Charge20;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\Commodity;
use App\Helper;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

/**
 * Class CommodityChargeTestCommand
 * 根据库龄及货物类型，来判断当天应收取多少仓租
 * @package App\Console\Commands\Charge20
 */
class CommodityChargeTestCommand extends Command
{
    protected $signature = 'test:2-commodity-charge';

    protected $description = '根据库龄及货物类型，来判断当天应收取多少仓租';

    public function handle()
    {
        $logfile = "charge-20-test-log";
        Helper::writeLog($logfile, '----小包库龄仓租测试-----');

        $commodities = Commodity::where('SKU', 'like', 'STORAGE_20_NEW_TEST_2022-01-09' . '%')->get();
        foreach ($commodities as $commodity){
            //构建储位数据
            $warehouse_id = 88;
            $warehouseStorage = factory(WarehousesStorage::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $warehouse_id,
            ]);
            // 生成上架批次数据
            $warehouseStorageCommodity = factory(WarehousesStorageCommodity::class)->create([
                'warehouse_id' => $warehouse_id,
                'container_id' => $warehouseStorage->container_id,
            ]);
            $commodityType = $warehouseStorageCommodity->container->commodity->getCommodityType();
            $putOnDays = $warehouseStorageCommodity->putOnDays();

            $price = $warehouseStorageCommodity->getCurrentPrice();
            $log = "type: commodity, SKU:{$commodity->SKU} weight: {$commodity->weight}, length: {$commodity->length}, width: {$commodity->width}, height: {$commodity->height}, type: {$commodityType} putOnDays: {$putOnDays} price: {$price}";
            Helper::writeLog($logfile, $log);

            //输出日志完成，把构建的数据删除
            $warehouseStorage->delete();
            $warehouseStorageCommodity->delete();
        }


        Helper::writeLog($logfile, '----大宗库龄仓租测试-----');
        $commodities = BulkCommodity::where('SKU', 'like', 'STORAGE_20_NEW_BULK_TEST_2022-01-09' . '%')->get();
        foreach ($commodities as $commodity){
            $commodityType = $commodity->getCommodityType();

            // 构建上架批次
            $box_item = factory(BulkStorageBoxItem::class)->make([
                'commodity_id' => $commodity->id,
                'box_id' => 1111,
            ]);
            $putOnDays = $box_item->putOnDays();
            $price = $box_item->getCurrentPrice();

            $log = "type: bulk,SKU:{$commodity->SKU} weight: {$commodity->weight}, length: {$commodity->length}, width: {$commodity->width}, height: {$commodity->height},type: {$commodityType} putOnDays: {$putOnDays} price: {$price}";
            Helper::writeLog($logfile, $log);

            //输出日志完成，把构建的数据删除
            $box_item->delete();
        }
    }
}
