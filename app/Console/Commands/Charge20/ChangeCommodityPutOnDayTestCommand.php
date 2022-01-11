<?php

namespace App\Console\Commands\Charge20;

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
 * 需求：指定每个产品的1-5个库存的上架时间到1天、5天、10天、20天、30天、60天前，就是直接改上架日期，人为改大库龄。
 */
class ChangeCommodityPutOnDayTestCommand extends Command
{
    protected $signature = 'test:7-commodity-put-on-at  {--days=1} {--created_at="2022-01-09 14:00:00"}';

    protected $description = '修改上架时间测试脚本';


    /**
     * 手动修改这一批的上架时间
     *
     */
    private function modifyPutOnAt($days, $created_at){
        $logfile = "change-commodity-put-on-at-test-log";
        $storages = WarehousesStorageCommodity::where('created_at', '>', $created_at)->get();
        foreach($storages AS $storage) {
            // 只修改特定商品
            if (!$storage->container->commodity || ! Str::contains($storage->container->commodity->SKU, 'STORAGE_20_TEST_2022-01-11')){
                continue;
            }
            $oldPutOnAt = $storage->put_on_at ;
            $storage->put_on_at = Carbon::parse($storage->put_on_at)->subDays($this->option('days'));
            $storage->save();

            $log = "小包上架时间修改,SKU {$storage->container->commodity->SKU},储位: {$storage->container_id} - {$storage->id} , 原上架时间：$oldPutOnAt, 现上架时间： $storage->put_on_at";
            Helper::writeLog($logfile, $log);
        }

        $storages = BulkStorageBoxItem::where('created_at', '>', $created_at)->get();
        foreach($storages AS $storage) {
            // 只修改特定商品
            if (!$storage->commodity || ! Str::contains($storage->commodity->SKU, 'STORAGE_20_BULK_TEST_2022-01-11')){
                continue;
            }
            $oldPutOnAt = $storage->put_on_at ;
            $storage->put_on_at = Carbon::parse($storage->put_on_at)->subDays($this->option('days'));
            $storage->save();

            $log = "大宗上架时间修改,SKU {$storage->commodity->SKU}, 批次数量: {$storage->count} - {$storage->id} , 原上架时间：$oldPutOnAt, 现上架时间： $storage->put_on_at";
            Helper::writeLog($logfile, $log);
        }
    }


    public function handle()
    {
        $created_at = $this->option('created_at');

        $this->modifyPutOnAt(1, $created_at);

        $times = [1,5,10,20,30,60];
        $countArr = [1,2,3,4,5];


        foreach ($times as $day){
            echo "准备小包上架 $day 的批次";
            $now = Carbon::now();
            $count = Arr::random($countArr);
            $this->call('test:4-warehouse-entry', [
                '--count' => $count
            ]);

            echo "准备大宗上架 $day 的批次";
            $this->call('test:4-bulk-warehouse-entry', [
                '--count' => $count
            ]);

            echo "准备修改批次上架时间";

            $this->modifyPutOnAt($day, $now);
            sleep(10);
        }
    }
}
