<?php

namespace Tests\Feature\Models;

use App\BulkStorageBoxItem;
use App\Helper;
use App\RangeMatcher;
use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * @deprecated 此测试文件是为了测试 大宗库龄仓租的各种价格和折扣，
 * 现大宗库存仓租已经与小包合并，此测试文件已经废弃
 */
class BulkStorageBoxItemTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /**
     * 测试 getCurrentPrice 函数
     */
//    public function testGetCurrentPrice()
//    {
//        $this->mockUserPanel([]);
//        // 先加载价格表
//        $priceTableFilePath = config_path() . '/storage/price_table/bulk_commodity.csv';
//        $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];
//
//        $item = factory(BulkStorageBoxItem::class)->create();
//
//        // 获得货型
//        $commodityType = $item->commodity->getCommodityType();
//        $currentPrice = $item->getCurrentPrice($priceTable);
//
//        foreach ($priceTable["price_table"] as $record) {
//            $dayRange = $record['days'];
//            $mather = new RangeMatcher($dayRange);
//            if ($mather->matching($item->putOnDays())) {
//                $lowerCommodityType = trim(strtolower($commodityType));
//                $price = $record[$lowerCommodityType] ?? $record[$commodityType];
//                $this->assertEquals($currentPrice, $price);
//                break;
//            }
//        }
//    }
//
//    /***
//     * 测试大宗获取储位折扣函数
//     */
//    public function testGetStorageChargeDiscount()
//    {
//        $mockDiscount = [ // mock 面板返回的折扣值
//            'T_LRG' => [
//                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//            ],
//            'T_STD' => [
//                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//            ],
//            'T_Oversize' => [
//                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
//            ],
//        ];
//        $this->mockUserPanel([], ['getDiscount' => ['return' => $mockDiscount]]);
//        $item = factory(BulkStorageBoxItem::class)->create();
//        $warehouse_id = $item->box->container->warehouse_id;
//        $bulkDiscount = $item->commodity->user->getBulkStorageDiscount($warehouse_id);
//        $commodityType = $item->commodity->getCommodityType();
//        // 库龄时间
//        $putOnDaysList = [30, 60, 90, 120, 180, 360, 9999];
//        foreach ($putOnDaysList as $idx => $putOnDays) {
//            $discount = $item->getStorageChargeDiscount($commodityType, $putOnDays);
//            $discountByPath = $item->getStorageChargeDiscountByPath($bulkDiscount, $commodityType, $putOnDays);
//            $range = array_keys($mockDiscount[$commodityType])[$idx];
//            $this->assertEquals($discount, $mockDiscount[$commodityType][$range]);
//            $this->assertEquals($discountByPath, $mockDiscount[$commodityType][$range]);
//        }
//    }
//
//    /***
//     * 测试大宗获取储位折扣函数
//     */
//    public function testGetStorageChargeDiscountNull()
//    {
//        $this->mockUserPanel();
//        $item = factory(BulkStorageBoxItem::class)->create();
//        $commodityType = $item->commodity->getCommodityType();
//        // 库龄时间
//        $putOnDaysList = [30, 60, 90, 120, 180, 360, 9999];
//        foreach ($putOnDaysList as $idx => $putOnDays) {
//            $discount = $item->getStorageChargeDiscount($commodityType, $putOnDays);
//            $this->assertNull($discount);
//        }
//    }
//
//    /**
//     * 测试 面板和本地价格表叠加
//     */
//    public function testGetBulkPriceTable()
//    {
//        $mockPriceTable = [ // mock 面板返回的折扣值
//            [
//                "days" =>  "(0-30",
//                "T_LRG" =>  0.35,
//                "T_STD" =>  0.35,
//                "T_Oversize" =>  0.35
//            ]
//        ];
//        $warehouse = factory(Warehouse::class)->create();
//        $this->mock("user_panel", function ($mock) use ($mockPriceTable) {
//            $mock->shouldReceive('pushUser')->withAnyArgs();
//            $mock->shouldReceive('getVendorConfig')->withAnyArgs()->andReturn($mockPriceTable);
//        });
//        $bulkPriceTable = BulkStorageBoxItem::getBulkPriceTable(1, $warehouse->id);
//        // 因为面板有值，此时面板的会覆盖本地的
//        $this->assertEquals($bulkPriceTable, ['price_table' => $mockPriceTable]);
//
//
//        $mockPriceTable = [];
//        $this->mock("user_panel", function ($mock) use ($mockPriceTable) {
//            $mock->shouldReceive('pushUser')->withAnyArgs();
//            $mock->shouldReceive('getVendorConfig')->withAnyArgs()->andReturn($mockPriceTable);
//        });
//        $bulkPriceTable = BulkStorageBoxItem::getBulkPriceTable(1, $warehouse->id);
//        // 测试面板没有值， 此时会是本地的
//        $priceTableFilePath = config_path() . '/storage/price_table/bulk_commodity.csv';
//        $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];
//        $this->assertEquals($bulkPriceTable, $priceTable);
//    }
}
