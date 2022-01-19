<?php

namespace App\Console\Commands\Charge20_1;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 大宗头程上架测试脚本
 */
class BulkWarehouseEntryTestCommand extends Command
{
    protected $signature = 'test_2:2_4-bulk-warehouse-entry {--count=10}';

    protected $description = '测试退仓上架';


    public function handle()
    {
        $count = $this->option("count");
        $commodities = BulkCommodity::where('SKU', 'like', 'XSTORAGE_20_BULK_TEST_' . '%')
            ->get()->filter(function ($commodity){
                 $arr = explode("_", $commodity->SKU);
                 return Arr::last($arr) >= 61 && Arr::last($arr) <= 80;
            });

        //
    }
}
