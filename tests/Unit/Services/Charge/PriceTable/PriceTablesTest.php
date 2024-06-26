<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Helper;
use Mockery;
use Tests\FeatureTestCase;
use Illuminate\Support\Facades\Storage;

class PriceTablesTest extends FeatureTestCase
{
    public function getAllPriceTables($dir)
    {
        $res = [];
        $files = scandir($dir);
        foreach ($files as $file) {
            if ($file == '.' || $file == '..') {
                continue;
            }
            if (is_dir($dir . '/' . $file)) {
                $res = array_merge($res, $this->getAllPriceTables($dir . '/' . $file));
                continue;
            }
            $ext = pathinfo($file, PATHINFO_EXTENSION);
            if ($ext != 'csv') {
                continue;
            }
            $res[] = $dir . '/' . $file;
        }
        return $res;
    }

    /**
     * @group Unit/PriceTable
     * 测试所有价格表重量区间连续性
     */
    public function testPirceTableWeightContinuance()
    {
        $priceTablePath = config_path('shipping/price_tables');
        $priceTables = $this->getAllPriceTables($priceTablePath);
        foreach ($priceTables as $fielname) {
            $weights = array_column(Helper::readCsv($fielname), 'weight');
            $first = true;
            $next = 0;
            foreach ($weights as $range) {
                list($left,$right) = explode('-', $range);
                if ($first) {
                    // 起始值有左开区间
                    $this->assertTrue(strpos($left, '(') == 0, "$fielname 中的 $left 没有左开区间");
                    $first = false;
                    $left = ltrim($left, '(');
                    $next = $left;
                }
                // 结束值有右开区间
                $this->assertTrue(strpos($right, ')') == strlen($right) - 1, "$fielname 中的 $right 没有右开区间");
                // 连续
                $this->assertEquals($next, $left, "$fielname 中的 $left - $right 不连续");
                $next = rtrim($right, ')');
            }
        }
    }
    /**
     * @group Unit/PriceTable
     * 测试所有价格表区间值不包含9999999
     */
    public function testPirceTableValue()
    {
        $priceTablePath = config_path();
        $priceTables = $this->getAllPriceTables($priceTablePath);
        foreach ($priceTables as $fielname) {
            $fileConfig = Helper::readCsv($fielname);
            // 配置表首列
            $firstColumn = array_keys($fileConfig[0])[0];
            $columns = array_column($fileConfig, $firstColumn);
            foreach ($columns as $col) {
                $this->assertTrue(preg_match('/9999+/', $col) == 0, "$fielname 中的 $col ,建议使用 INF 替代 99999");
            }
        }
    }
}
