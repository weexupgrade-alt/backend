<?php

namespace Tests\Feature\Admin;

use Carbon\Carbon;
use Tests\FeatureTestCase;
use App\Models\ExternalShortLink;
use App\Models\TruckDeliveryOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckDeliveryOrderControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([], [
            'getTruckChargesWithDefault' => []
        ]);
    }

    /**
     * 访问卡车送货单成功
     *
     * @group TruckService
     */
    public function testTruckDevliveryOrderInfoSuccess()
    {
        $code = ExternalShortLink::genCode();
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $link = ExternalShortLink::create([
            'code' => $code,
            'linkable_id' => $delivery->id,
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => route('external.truck-delivery-order-detail', ['code' => $code])
        ]);
        $res = $this->get(route('external.truck-delivery-order-detail', ['code' => $code]))
            ->assertStatus(200)->decodeResponseJson();
        $this->assertFalse($link->refresh()->isValid());
        // 返回的上传码是有效的
        $this->assertTrue(isset($res['data']['upload_code']));
        $newLink = ExternalShortLink::where('code', $res['data']['upload_code'])->first();
        $this->assertTrue($newLink->isValid());
    }
    /**
     * 访问卡车送货单失败 - Code不正确
     *
     * @group TruckService
     */
    public function testTruckDevliveryOrderInfoWithWrongCodeFail()
    {
        $code = ExternalShortLink::genCode();
        ExternalShortLink::create([
            'code' => $code,
            'linkable_id' => $this->faker()->numerify('####'),
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => $this->faker()->word(),
        ]);
        $this->get(route('external.truck-delivery-order-detail', ['code' => $code]))
        ->assertStatus(422)
        ->assertSeeText('\u672a\u627e\u5230\u5173\u8054\u7684\u9001\u8d27\u5355'); // 未找到关联的送货单
    }
    /**
     * 访问卡车送货单失败 - Code为空
     *
     * @group TruckService
     */
    public function testTruckDevliveryOrderInfoWithNullCodeFail()
    {
        $this->get(route('external.truck-delivery-order-detail'))
        ->assertStatus(422)
        ->assertSeeText('Code\u65e0\u6548'); // Code无效
    }
    /**
     * 上传卡车送货单成功
     *
     * @group TruckService
     */
    public function testTruckDevliveryOrderUploadSuccess()
    {
        $code = ExternalShortLink::genCode();
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $link = ExternalShortLink::create([
            'code' => $code,
            'linkable_id' => $delivery->id,
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => route('external.truck-delivery-order-detail', ['code' => $code])
        ]);
        $this->postJson(
            route(
                'external.truck-delivery-order-upload',
                ['code' => $code,'do_url' => $this->faker->word()]
            )
        )
        ->assertStatus(200);
        $link->refresh();
        $this->assertFalse($link->isValid());
    }
    /**
     * 上传卡车送货单DO失败 - DO为空
     *
     * @group TruckService
     */
    public function testTruckDevliveryOrderUploadWithNullDoFail()
    {
        $code = ExternalShortLink::genCode();
        $delivery = factory(TruckDeliveryOrder::class)->create();
        ExternalShortLink::create([
            'code' => $code,
            'linkable_id' => $delivery->id,
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => route('external.truck-delivery-order-detail', ['code' => $code])
        ]);
        $this->postJson(route('external.truck-delivery-order-upload', ['code' => $code]))
        ->assertStatus(422)
        ->assertSeeText('\u8bf7\u4e0a\u4f20DO\u6587\u4ef6'); // 请上传DO文件
    }
}
