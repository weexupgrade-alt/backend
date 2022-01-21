<?php

namespace App\Console\Commands\Charge20_2;

use App\BulkCommodity;
use App\Commodity;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 随机货物类型测试脚本
 */
class CommodityTypeTestCommand2 extends Command
{
    protected $signature = 'test_2:1-commodity-type';

    protected $description = '二阶段测试创建货物，并验证货物类型';

    public function handle()
    {
        $logfile = "x_charge-20-test-log";
        Helper::writeLog($logfile, '----随机测试100个小包产品-----');
        for ($i = 0 ; $i < 100 ; $i ++ ){
            $commodity = factory(Commodity::class)->create([
                'user_id' => 81001,
                'SKU' => 'XSTORAGE_20_TEST_2022-01-22'. Carbon::now()->toDateString() . '_' . $i,
                'barCode' => 'XSTORAGE_20_TEST_2022-01-22'. Carbon::now()->toDateString() . '_' . $i,
            ]);
            $type = $commodity->getCommodityType();
            $log = "创建小包商品: sku: {$commodity->SKU}, weight: {$commodity->weight}, length: {$commodity->length}, width: {$commodity->width}, height: {$commodity->height}, type: {$type}, 小包";
            Helper::writeLog($logfile, $log);
        }

        Helper::writeLog($logfile, '----随机测试100个大包产品-----');
        for ($i = 0 ; $i < 100 ; $i ++ ){
            $commodity = factory(BulkCommodity::class)->create([
                'user_id' => 81001,
                'SKU' => 'XSTORAGE_20_BULK_TEST_2022-01-22'. Carbon::now()->toDateString()  . '_' .  $i,
                'barCode' => 'XSTORAGE_20_BULK_TEST_2022-01-22'. Carbon::now()->toDateString()  . '_' .  $i,
            ]);
            $type = $commodity->getCommodityType();
            $log = "创建大宗商品: sku: {$commodity->SKU},  weight: {$commodity->weight}, length: {$commodity->length}, width: {$commodity->width}, height: {$commodity->height}, type: {$type}";
            Helper::writeLog($logfile, $log);
        }
    }
}
