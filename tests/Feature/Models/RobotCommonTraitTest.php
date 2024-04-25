<?php

namespace Tests\Feature\Models;

use App\BulkCommodity;
use App\Commodity;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use App\Http\Controllers\Traits\RobotCommonTrait;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithFaker;

class RobotCommonTraitTest extends FeatureTestCase
{
    use WithFaker;
    use RobotCommonTrait;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试可搜索的料箱编码
     * @group Robots
     */
    public function testScanableLabelSn()
    {
        $this->assertTrue($this->labelScanable('T001'));
        $this->assertTrue($this->labelScanable('P30001'));
        $this->assertTrue($this->labelScanable('P61001'));
        $this->assertTrue($this->labelScanable('P90001'));
        $this->assertTrue($this->labelScanable('P99999'));
        $this->assertFalse($this->labelScanable('t191'));
        $this->assertFalse($this->labelScanable('P33334'));
        $this->assertFalse($this->labelScanable('P61999'));
        $this->assertFalse($this->labelScanable('p33333'));
        $this->assertFalse($this->labelScanable('X6666'));
        $this->assertFalse($this->labelScanable('tx001'));
        $this->assertFalse($this->labelScanable('TAAA'));
        $this->assertFalse($this->labelScanable('XABCD'));
    }
    /**
     * 创建小包商品失败 - 包含保留料箱编码
     * @group Robots
     */
    public function testCommodityCreateFail()
    {
        $barcode = 'X1001';
        $this->expectExceptionMessage("商品条码{$barcode}已经被占用");
        Commodity::create([
            'SKU' => $this->faker->numberBetween(500000, 50000000),
            'barCode' => $barcode,
            'declareEnglishName' => $this->faker->name(),
            'declareChineseName' => $this->faker->name(),
            'description' => $this->faker->word(),
            'declareValue' => $this->faker->numberBetween(100, 2000),
            'weight' => 50,
            'length' => 10,
            'width' => 10,
            'height' => 10,
            'platformSKU' => $this->faker->word(),
            'hsCode' => $this->faker->word(),
            'provenance' => $this->faker->word(),
            'hasBattery' => $this->faker->boolean(),
            'state' => "enabled",
            'image' => "",
            'url' => "",
            'category_id' => $this->faker->randomElement(config('commodity_categories'))['id'],
            'sorting_count' => $this->faker->randomNumber(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'lower_than' => $this->faker->randomNumber(),
            'shopify_id' => $this->faker->word(),
            'user_id' => 80000
        ]);
    }
    /**
     * 更新小包商品失败 - 包含保留料箱编码
     * @group Robots
     */
    public function testCommodityUpdateFail()
    {
        $barcode = 'P31011';
        $commodity = factory(Commodity::class)->create();
        $this->expectExceptionMessage("商品条码{$barcode}已经被占用");
        $commodity->barCode = $barcode;
        $commodity->save();
    }
    /**
     * 创建大宗商品失败 - 包含保留料箱编码
     * @group Robots
     */
    public function testBulkCommodityCreateFail()
    {
        $barcode = 'X1010';
        $this->expectExceptionMessage("商品条码{$barcode}已经被占用");
        BulkCommodity::create([
            'SKU' => $this->faker->numberBetween(500000, 50000000),
            'barCode' => $barcode,
            'declareEnglishName' => $this->faker->name(),
            'declareChineseName' => $this->faker->name(),
            'description' => $this->faker->word(),
            'declareValue' => $this->faker->numberBetween(100, 2000),
            'weight' => 50,
            'length' => 10,
            'width' => 10,
            'height' => 10,
            'platformSKU' => $this->faker->word(),
            'hsCode' => $this->faker->word(),
            'provenance' => $this->faker->word(),
            'hasBattery' => $this->faker->boolean(),
            'state' => "enabled",
            'image' => "",
            'url' => "",
            'category_id' => $this->faker->randomElement(config('commodity_categories'))['id'],
            'sorting_count' => $this->faker->randomNumber(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'lower_than' => $this->faker->randomNumber(),
            'return_scan' => $this->faker->randomNumber(),
            'user_id' => 80000
        ]);
    }
    /**
     * 更新大宗商品失败 - 包含保留料箱编码
     * @group Robots
     */
    public function testBulkCommodityUpdateFail()
    {
        $barcode = 'P99999';
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $this->expectExceptionMessage("商品条码{$barcode}已经被占用");
        $bulkCommodity->barCode = $barcode;
        $bulkCommodity->save();
    }
}
