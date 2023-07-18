<?php

namespace Tests\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\User;
use App\WeightConverter;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class BulkOutboundOrderDeliveryBoxWeightIdentifyTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }


    /**
     * @param mixed $delivery
     * @param mixed $commodity
     * @return BulkOutboundOrderDeliveryBox|\Illuminate\Database\Eloquent\Collection|\Illuminate\Database\Eloquent\Model|mixed
     */
    public function getBoxByWeight($delivery, $commodity, $weight): mixed
    {
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'weight' => $weight,
            'weight_unit' => null,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        return $box;
    }

    /**
     * 测试正常情况
     * @test
     * @return void
     */
    public function testHandle(): void
    {
        $commodity = factory(BulkCommodity::class)->create();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);

        // 这个box重量按照商品重量为g计算，并设置5%的误差
        $box1 = $this->getBoxByWeight($delivery, $commodity, $commodity->weight * 0.95);

        // 这个box重量按照商品重量转lb计算，并设置5%的误差
        $weightLB = (new WeightConverter($commodity->weight * 1.05, 'g'))->getWeightInUnit('lb');
        $box2 = $this->getBoxByWeight($delivery, $commodity, $weightLB);

        // 这个box重量乱填
        $box3 = $this->getBoxByWeight($delivery, $commodity, 0.1);

        $this->artisan("manuals:data:bulk-outbound-order-delivery-box-weight-identify --save=1")
            ->assertExitCode(0);

        $afterBox1 = BulkOutboundOrderDeliveryBox::find($box1->id);
        $afterBox2 = BulkOutboundOrderDeliveryBox::find($box2->id);
        $afterBox3 = BulkOutboundOrderDeliveryBox::find($box3->id);

        $this->assertEquals('g', $afterBox1->weight_unit);
        $this->assertEquals('lb', $afterBox2->weight_unit);
        $this->assertEquals(null, $afterBox3->weight_unit);

        // box3 应当被记录到 csv 文件中
        $csvPath = storage_path('logs/bulk-outbound-order-delivery-box-weight-correct.csv');
        $this->assertFileExists($csvPath);
        $log = file_get_contents($csvPath);
        $this->assertStringContainsString($box3->id, $log);
    }
}
