<?php

namespace App\Console\Commands\Charge20;

use App\BulkCommodity;
use App\Commodity;
use App\Helper;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 修改上架时间脚本
 */
class ChangeCommodityPutOnDayTestCommand extends Command
{
    protected $signature = 'test:7-commodity-put-on-at  {--days=1}';

    protected $description = '修改上架时间测试脚本';


    public function handle()
    {
        $logfile = "change-commodity-put-on-at-test-log";

        $storages = WarehousesStorageCommodity::where('created_at', '>', '2022-01-07')->get();
        foreach($storages AS $storage) {
            $oldPutOnAt = $storage->put_on_at ;
            $storage->put_on_at = Carbon::parse($storage->put_on_at)->subDays($this->option('days'));
            $storage->save();

            $log = "小包， 储位: {$storage->container_id} - {$storage->id} , 原上架时间：$oldPutOnAt, 现上架时间： $storage->put_on_at";
            Helper::writeLog($logfile, $log);
        }

    }
}
