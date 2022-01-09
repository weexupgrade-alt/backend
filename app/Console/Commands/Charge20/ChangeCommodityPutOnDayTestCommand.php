<?php

namespace App\Console\Commands\Charge20;

use App\BulkStorageBoxItem;
use App\Helper;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 修改上架时间脚本
 */
class ChangeCommodityPutOnDayTestCommand extends Command
{
    protected $signature = 'test:7-commodity-put-on-at  {--days=1} {--created_at="2022-01-09 14:00:00"}';

    protected $description = '修改上架时间测试脚本';


    public function handle()
    {
        $created_at = $this->option('created_at');

        $logfile = "change-commodity-put-on-at-test-log";

        $storages = WarehousesStorageCommodity::where('created_at', '>', $created_at)->get();
        foreach($storages AS $storage) {
            // 只修改特定商品
            if (!$storage->container->commodity || ! Str::contains($storage->container->commodity->SKU, 'STORAGE_20_NEW_TEST_2022-01-09')){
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
            if (!$storage->commodity || ! Str::contains($storage->commodity->SKU, 'STORAGE_20_NEW_BULK_TEST_2022-01-09')){
                continue;
            }
            $oldPutOnAt = $storage->put_on_at ;
            $storage->put_on_at = Carbon::parse($storage->put_on_at)->subDays($this->option('days'));
            $storage->save();

            $log = "大宗上架时间修改,SKU {$storage->commodity->SKU}, 批次数量: {$storage->count} - {$storage->id} , 原上架时间：$oldPutOnAt, 现上架时间： $storage->put_on_at";
            Helper::writeLog($logfile, $log);
        }

    }
}
