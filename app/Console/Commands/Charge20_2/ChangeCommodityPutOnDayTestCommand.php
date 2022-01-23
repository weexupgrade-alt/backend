<?php

namespace App\Console\Commands\Charge20_2;

use App\BulkStorageBoxItem;
use App\Helper;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 需求：指定每个产品的1-5个库存的上架时间到1天、5天、10天、20天、30天、60、100天前，就是直接改上架日期，人为改大库龄。
 */
class ChangeCommodityPutOnDayTestCommand extends Command
{
    protected $signature = 'test_2:7-commodity-put-on-at {--created_at="2022-01-09 14:00:00"}';

    protected $description = '修改上架时间测试脚本';

    /**
     * 手动修改这一批的上架时间
     */
    private function modifyPutOnAt($days, $created_at){
        $logfile = "charge-20-test-log";
        $storages = WarehousesStorageCommodity::where('created_at', '>=', $created_at)->get();
        foreach($storages AS $storage) {
            // 只修改特定商品
            if (!$storage->container->commodity || ! Str::contains($storage->container->commodity->SKU, 'XSTORAGE_20_TEST_2022-01-22')){
                continue;
            }
            $oldPutOnAt = $storage->put_on_at ;
            $storage->put_on_at = Carbon::parse($storage->put_on_at)->subDays($days);
            $storage->save();

            $log = "小包上架时间修改,SKU {$storage->container->commodity->SKU},储位: {$storage->container_id} - {$storage->id} , 原上架时间：$oldPutOnAt, 现上架时间： $storage->put_on_at";
            Helper::writeLog($logfile, $log);
        }

        $storages = BulkStorageBoxItem::where('created_at', '>=', $created_at)->get();
        foreach($storages AS $storage) {
            // 只修改特定商品
            if (!$storage->commodity || ! Str::contains($storage->commodity->SKU, 'XSTORAGE_20_BULK_TEST_2022-01-22')){
                continue;
            }
            $oldPutOnAt = $storage->put_on_at ;
            $storage->put_on_at = Carbon::parse($storage->put_on_at)->subDays($days);
            $storage->save();

            $log = "大宗上架时间修改,SKU {$storage->commodity->SKU}, 批次数量: {$storage->count} - {$storage->id} , 原上架时间：$oldPutOnAt, 现上架时间： $storage->put_on_at";
            Helper::writeLog($logfile, $log);
        }
    }


    public function handle()
    {
        $times = [1,5,10,20,30,60,100];
        $countArr = [1,2,3,4,5];

        foreach ($times as $day){
            $now = Carbon::now();
            $count = Arr::random($countArr);

            echo "准备小包上架 $day 的批次";
            $this->call('test_2:2_0-commodity-to-bulk-entry', [
                '--start' => 1,
                '--end' => 100,
                '--count' => $count,
            ]);

            echo "准备大宗上架 $day 的批次";
            $this->call('test_2:2_1-bulk-warehouse-entry-truck-untransport', [
                '--start' => 1,
                '--end' => 20,
                '--count' => $count,
            ]);
            $this->call('test_2:2_2-bulk-warehouse-entry-transport', [
                '--start' => 21,
                '--end' => 40,
                '--count' => $count,
            ]);
            $this->call('test_2:2_3-bulk-warehouse-entry-truck-transport', [
                '--start' => 41,
                '--end' => 60,
                '--count' => $count
            ]);
            $this->call('test_2:2_4-bulk-return-entry', [
                '--start' => 61,
                '--end' => 80,
                '--count' => $count,
            ]);

            //小转大，因为前面已经上架了小包了，这里不用再上架
            $this->call('test_2:2_5-common-commodity-to-bulk', [
                '--start' => 81,
                '--end' => 90,
                '--count' => $count,
            ]);

            //大转小，先上架，上架之后不转换为小包了，
            $this->call('test_2:2_0-bulk-to-commodity-entry', [
                '--start' => 91,
                '--end' => 100,
                '--count' => $count,
            ]);

            echo "准备修改批次上架时间";

            $this->modifyPutOnAt($day, $now);
            sleep(10);
        }
    }
}
