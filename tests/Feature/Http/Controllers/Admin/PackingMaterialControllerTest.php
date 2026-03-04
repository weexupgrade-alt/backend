<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\OutboundOrder;
use App\PackingMaterial;
use App\Warehouse;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;

class PackingMaterialControllerTest extends FeatureTestCase
{
    // 方便生成fake数据
    use WithFaker;
    // 方便登录
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * 包材多币种选择
     * @test
     * @group test-packing-index-currency
     */
    public function testIndexWithPackingCurrency()
    {
        factory(PackingMaterial::class)->create([
            'currency' => Warehouse::CURRENCY_USD,
        ]);
        $packingMaterialCAD = factory(PackingMaterial::class)->create([
           'currency' => Warehouse::CURRENCY_CAD,
        ]);
        $response = $this->adminSignIn()->get('/admin/packing-materials');
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        $response = $this->adminSignIn()->get('/admin/packing-materials?' . http_build_query(['currency' => Warehouse::CURRENCY_USD]));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        $response = $this->adminSignIn()->get('/admin/packing-materials?' . http_build_query(['currency' => Warehouse::CURRENCY_CAD]));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);
        $this->assertEquals($packingMaterialCAD->name, $content['data']['data'][0]['name']);
    }

    /**
     * @test
     * @group test-packing-update-currency
     * @return void
     */
    public function testUpdateWithPackingCurrency()
    {
        $packing = factory(PackingMaterial::class)->create([
            'currency' => '',
        ]);

        $params = [
            "chinese_name" => "测试1",// @codingStandardsIgnoreLine
            "english_name" => "test1",
            "barcode" => "00001asd",
            "charge" => "1.00",
            "length" => "1.00",
            "width" => "1.00",
            "height" => "1.00",
            "weight" => "1.00",
            "type" => OutboundOrder::PACKAGE_TYPE_BOX,
            "id" => "507590691602436096",
            "created_at" => "2023-06-08T16:32:19.000000Z",
            "updated_at" => "2023-06-08T16:32:19.000000Z",
            "full_barcode" => "[PKG]00001asd"
        ];

        $response = $this->adminSignIn()->patch('/admin/packing-materials/' . $packing->id, $params);

        $response->assertStatus(400);

        $params['currency'] = Warehouse::CURRENCY_USD;
        $response = $this->adminSignIn()->patch('/admin/packing-materials/' . $packing->id, $params);
        $response->assertStatus(200);

        $packing = PackingMaterial::query()->find($packing->id);
        $this->assertEquals(Warehouse::CURRENCY_USD, $packing->currency);
    }

    /**
     * @test
     * @group test-packing-update-currency
     * @return void
     */
    public function testStoreWithPackingCurrency()
    {
        $this->withoutExceptionHandling();
        $params = [
            "chinese_name" => "测试1", // @codingStandardsIgnoreLine
            "english_name" => "test1",
            "barcode" => "00001asd",
            "charge" => "1.00",
            "length" => "1.00",
            "width" => "1.00",
            "height" => "1.00",
            "weight" => "1.00",
            "type" => OutboundOrder::PACKAGE_TYPE_BOX,
            "id" => "507590691602436096",
            "created_at" => "2023-06-08T16:32:19.000000Z",
            "updated_at" => "2023-06-08T16:32:19.000000Z",
            "full_barcode" => "[PKG]00001asd",
            'currency' => Warehouse::CURRENCY_CAD,
        ];

        $response = $this->adminSignIn()->post('/admin/packing-materials', $params);
        $response->assertStatus(200);


        $packing = PackingMaterial::query()->first();
        $this->assertEquals(Warehouse::CURRENCY_CAD, $packing->currency);
    }
}
