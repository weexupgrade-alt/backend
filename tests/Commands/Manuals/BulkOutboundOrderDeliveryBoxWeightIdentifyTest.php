<?php

namespace Tests\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\PackingMaterial;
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
    public function generateBoxByWeight($delivery, $commodity, $weight, $packing): mixed
    {
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'weight' => $weight,
            'weight_unit' => null,
            'packing_material_id' => $packing->id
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
        $commodity = factory(BulkCommodity::class)->create([
            'weight' => rand(1500, 5000)
        ]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $packing = factory(PackingMaterial::class)->create();

        $actualWeight = $commodity->weight + $packing->weight;
        // 这个box重量按照商品重量转lb计算，并设置5%的误差
        $weightLB = (new WeightConverter($actualWeight * 1.05, 'g'))->getWeightInUnit('lb');
        $box1 = $this->generateBoxByWeight($delivery, $commodity, $weightLB, $packing);

        // 这个box重量按照商品重量转lb计算，并设置25%的误差
        $weightLB = (new WeightConverter($actualWeight * 1.25, 'g'))->getWeightInUnit('lb');
        $box2 = $this->generateBoxByWeight($delivery, $commodity, $weightLB, $packing);

        // 这个box重量按照商品重量转lb计算，并设置320%的误差
        $weightLB = (new WeightConverter($actualWeight * 4.2, 'g'))->getWeightInUnit('lb');
        $box3 = $this->generateBoxByWeight($delivery, $commodity, $weightLB, $packing);

        $this->artisan("manuals:data:bulk-outbound-order-delivery-box-weight-identify --save=1")
            ->assertExitCode(0);

        $afterBox1 = BulkOutboundOrderDeliveryBox::find($box1->id);
        $afterBox2 = BulkOutboundOrderDeliveryBox::find($box2->id);
        $afterBox3 = BulkOutboundOrderDeliveryBox::find($box3->id);

        // $box1 重量有应当被填充为了 商品重量 + 包材重量，单位为g
        $this->assertEquals('g', $afterBox1->weight_unit);
        $this->assertEquals($actualWeight, $afterBox1->getAttributes()['weight']);

        // $box2 重量不被填充
        $this->assertEquals(null, $afterBox2->weight_unit);
        $this->assertNotEquals($actualWeight, $afterBox2->getAttributes()['weight']);

        // $box3 出现在 csv 文件中
        $csvPath = storage_path('logs/bulk-outbound-order-delivery-box-weight-correct.csv');
        $this->assertFileExists($csvPath);
        $log = file_get_contents($csvPath);
        $this->assertStringContainsString($box3->id, $log);
    }
}
