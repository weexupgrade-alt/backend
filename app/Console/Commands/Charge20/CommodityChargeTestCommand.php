<?php

namespace App\Console\Commands\Charge20;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\Commodity;
use App\Helper;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Class CommodityChargeTestCommand
 * 根据库龄及货物类型，来判断当天应收取多少仓租
 * @package App\Console\Commands\Charge20
 */
class CommodityChargeTestCommand extends Command
{
    protected $signature = 'commodity-charge:run';

    protected $description = '根据库龄及货物类型，来判断当天应收取多少仓租';

    public function handle()
    {
        Helper::writeLog('commodity-charge-test', '----随机测试100个小包产品-----');
        for ($i = 0 ; $i < 100 ; $i ++ ){
            $commodity = factory(Commodity::class)->create([
                'SKU' => 'STORAGE_20_TEST_charge_'. Carbon::now()->toDateString() . $i,
                'user_id' => 81001,
            ]);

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
            $log = "SKU:{$commodity->SKU} weight: {$commodity->weight}, length: {$commodity->length}, width: {$commodity->width}, height: {$commodity->height}, type: {$commodityType} putOnDays: {$putOnDays} price: {$price}";
            Helper::writeLog('commodity-charge-test', $log);
        }


        Helper::writeLog('commodity-charge-test', '----随机测试100个大宗产品-----');
        for ($i = 0 ; $i < 100 ; $i ++ ){

            $commodity = factory(BulkCommodity::class)->create([
                'SKU' => 'STORAGE_20_TEST_charge_'. Carbon::now()->toDateString() . $i,
                'user_id' => 81001,
            ]);
            $commodityType = $commodity->getCommodityType();

            // 构建上架批次
            $box_item = factory(BulkStorageBoxItem::class)->make([
                'commodity_id' => $commodity->id,
                'box_id' => 1111,
            ]);

            $putOnDays = $box_item->putOnDays();
            $price = $box_item->getCurrentPrice();

            $log = "SKU:{$commodity->SKU} weight: {$commodity->weight}, length: {$commodity->length}, width: {$commodity->width}, height: {$commodity->height},type: {$commodityType} putOnDays: {$putOnDays} price: {$price}";
            Helper::writeLog('commodity-charge-test', $log);

        }
    }
}
