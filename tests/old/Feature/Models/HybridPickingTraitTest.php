<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\Http\Controllers\Traits\HybridPickingCommonTrait;
use App\Traits\HybridPickingTrait;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class HybridPickingTraitTest extends FeatureTestCase
{
    use WithFaker;
    use HybridPickingTrait;
    use HybridPickingCommonTrait;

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
        $this->assertTrue($this->labelScanable('P3X00101'));
        $this->assertTrue($this->labelScanable('P3X00130'));
        $this->assertTrue($this->labelScanable('P3X99901'));
        $this->assertTrue($this->labelScanable('P3X99930'));
        $this->assertTrue($this->labelScanable('P9X00101'));
        $this->assertTrue($this->labelScanable('P9X00190'));
        $this->assertTrue($this->labelScanable('P9X99901'));
        $this->assertTrue($this->labelScanable('P9X99990'));
        $this->assertTrue($this->labelScanable('PM99940'));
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
        $barcodes = [
            'W3X001',
            'P3X00101',
            'W9X001',
            'P9X00101',
            'PM00101',
            'M1001'
        ];

        foreach ($barcodes as $barcode) {
            $this->expectExceptionMessage("商品条码: {$barcode} 已经被占用");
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
    }

    /**
     * 更新小包商品失败 - 包含保留料箱编码
     * @group Robots
     */
    public function testCommodityUpdateFail()
    {
        $barcodes = [
            'W3X001',
            'P3X00101',
            'W9X001',
            'P9X00101',
        ];
        foreach ($barcodes as $barcode) {
            $commodity = factory(Commodity::class)->create();
            $this->expectExceptionMessage("商品条码: {$barcode} 已经被占用");
            $commodity->barCode = $barcode;
            $commodity->save();
        }
    }
}
