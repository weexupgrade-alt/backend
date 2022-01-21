<?php

namespace App\Console\Commands\Charge20_2;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\UserStatementException;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

/**
 * Class CommonCommodityToBulkTest
 * @package App\Console\Commands
 * 大宗头程上架测试脚本
 */
class BulkToCommodityTest extends Command
{
    protected $signature = 'test_2:2_6-bulk-to-commodity {--count=10} {--start=91} {--end=100}';

    protected $description = '测试大转小';

    public function handle()
    {
        $start = $this->option("start");
        $end = $this->option("end");

        //获取测试大宗商品
        $bulkCommodities = BulkCommodity::where('SKU', 'like', 'XSTORAGE_20_BULK_TEST_2022-01-22' . '%')
            ->get()->filter(function ($commodity) use ($start, $end){
                $arr = explode("_", $commodity->SKU);
                return Arr::last($arr) >= $start && Arr::last($arr) <= $end;
            });

        foreach ($bulkCommodities  as $bulkCommodity) {

            $barCode = $bulkCommodity->barCode;
            $changeCount = 1;
            $warehouseId = 1;

            $newBarCode = str_replace('BULK_TEST' , 'TEST', $barCode);

            \DB::transaction(function () use ($bulkCommodity, $changeCount, $warehouseId, $newBarCode) {

                $commodity = Commodity::query()
                    ->where('barCode', $newBarCode)
                    ->first();

                if (!$commodity) {
                    dd("对应的小包产品不存在", $newBarCode);
                }

                try {
                    $bulkCommodity->toCommodity($changeCount, $warehouseId, $commodity);
                    $log = "大转小, 大宗商品: {$bulkCommodity->SKU} , 小包商品: {$commodity->SKU}， 数量： {$changeCount}";
                    Helper::writeLog('charge-20-test-log', $log);
                } catch (UserStatementException $exception) {
                    Helper::writeLog('common-to-bulk-error', $exception->getFile() . ':' . $exception->getLine() . ':' . $exception->getMessage());
                }
            });
        }
    }
}
