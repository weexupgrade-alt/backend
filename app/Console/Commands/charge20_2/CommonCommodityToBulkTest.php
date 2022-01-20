<?php

namespace App\Console\Commands\Charge20_2;

use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\UserStatementException;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

/**
 * Class CommonCommodityToBulkTest
 * @package App\Console\Commands
 * 大宗头程上架测试脚本
 */
class CommonCommodityToBulkTest extends Command
{
    protected $signature = 'test_2:2_5-common-commodity-to-bulk';

    protected $description = '测试小转大';


    public function handle()
    {

        //获取测试大宗商品
        $commodities = Commodity::where('SKU', 'like', 'XSTORAGE_20_TEST_' . '%')
            ->get()->filter(function ($commodity) {
                $arr = explode("_", $commodity->SKU);
                return Arr::last($arr) >= 81 && Arr::last($arr) <= 90;
            });


        foreach ($commodities  as $commodity) {

            $barCode = $commodity->barCode;
            $changeCount = 1;
            $warehouseId = 1;

            $newBarCode = str_replace('TEST' , 'BULK_TEST', $barCode);

            \DB::transaction(function () use ($commodity, $changeCount, $warehouseId, $newBarCode) {
                $bulkCommodity = BulkCommodity::query()
                    ->where('barCode', $newBarCode)
                    ->first();

                $data = $commodity->toArray();
                $attributes = Commodity::changeAbleColumns();

                // 筛选能够作为转化参数的数据
                $data = array_filter($data, function ($v, $key) use ($attributes) {
                    return in_array($key, $attributes);
                }, ARRAY_FILTER_USE_BOTH);

                if (!$bulkCommodity) {
                    $bulkCommodity = new BulkCommodity($data);
                    $bulkCommodity->barCode = $newBarCode;
                    $bulkCommodity->save();
                }

                try {
                    $commodity->toBulkCommodity($changeCount, $warehouseId, $bulkCommodity);
                    $log = "小转大, 小包商品: {$commodity->SKU} , 大宗商品: {$bulkCommodity->SKU}， 数量： {$changeCount}";
                    Helper::writeLog('charge-20-test-log', $log);
                } catch (UserStatementException $exception) {
                    Helper::writeLog('common-to-bulk-error', $exception->getFile() . ':' . $exception->getLine() . ':' . $exception->getMessage());
                }
            });
        }
    }
}
