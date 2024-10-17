<?php

namespace Tests\Feature\Models;

use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Helper;
use App\RangeMatcher;
use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class BulkStorageHistoryTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /***
     * 测试大宗获取储位折扣函数 - 非转运
     */
    public function testGetStorageChargeDiscount()
    {
        $mockDiscount = [ // mock 面板返回的折扣值
            'T_LRG' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
            'T_STD' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
            'T_Oversize' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
        ];
        $this->mockUserPanel([], ['getDiscount' => ['return' => $mockDiscount]]);
        $history = factory(BulkStorageHistory::class)->create([
            'type' => $this->faker->randomElement([BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK]), // 非转运
        ]);
       // 库龄时间
        $putOnDaysList = [30, 60, 90, 120, 180, 360, 9999];
        foreach (array_keys($mockDiscount) as $commodityType) {
            foreach ($putOnDaysList as $idx => $putOnDays) {
                $discount = $history->getStorageChargeDiscount($commodityType, $putOnDays);
                $range = array_keys($mockDiscount[$commodityType])[$idx];
                $this->assertEquals($discount, $mockDiscount[$commodityType][$range]);
            }
        }
    }

    /***
     * 测试大宗获取储位折扣函数 - 转运
     */
    public function testGetTransportStorageChargeDiscount()
    {
        $mockDiscount = ['value' => $this->faker->randomFloat(2, 0, 1)];
        $this->mockUserPanel([], ['getDiscount' => ['return' => $mockDiscount]]);
        $history = factory(BulkStorageHistory::class)->create([
            'type' => $this->faker->randomElement([BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK]), // 转运
        ]);
        $discount = $history->getStorageChargeDiscount();
        $this->assertEquals($discount, $mockDiscount['value']);
    }
    /***
     * 测试大宗获取储位(折扣0(重要))函数 - 转运
     */
    public function testGetTransportStorageChargeDiscountZero()
    {
        $mockDiscount = ['value' => 0];
        $this->mockUserPanel([], ['getDiscount' => ['return' => $mockDiscount]]);
        $history = factory(BulkStorageHistory::class)->create([
            'type' => $this->faker->randomElement([BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK]), // 转运
        ]);
        $discount = $history->getStorageChargeDiscount();
        $this->assertEquals($discount, 0);
    }
}
