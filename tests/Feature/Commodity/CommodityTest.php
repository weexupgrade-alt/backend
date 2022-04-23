<?php

namespace Tests\Feature\Commodity;

use App\Commodity;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\ZiptoTestCase;


/**
 * Class CommodityTest
 * @package Tests\Feature\commodity
 * 小包测试
 */
class CommodityTest extends ZiptoTestCase
{
    use RefreshDatabase;

    public $user;
    private $commodity;

    /**
     * 创建小包
     */
    public function testCreate()
    {
        $this->commodity = factory(Commodity::class)->make();
        $this->user = User::find($this->commodity->user_id);
        $response = $this->requestWithUser($this->user)->postJson("/home/commodities", $this->commodity->toArray());
        $response->assertSuccessful();
    }

    /**
     * 客户更改小包测试
     */
    public function testClientUpdate()
    {
        $commodity = Commodity::first();

        // 1, 测试 image
        $data = $commodity->toArray();
        $data['image'] = "something";
        $response = $this->requestWithUser($commodity->user)->patchJson(route("home.commodities.update", [
            'commodity' => $commodity->id
        ]), $data);
        $response->assertStatus(422);

        //2, 测试不能更新长宽高尺寸
        $data = $commodity->toArray();
        $data['width'] = $data['width'] + 1;
        $data['weight'] = $data['weight'] + 1;
        $data['height'] = $data['height'] + 1;
        $data['length'] = $data['length'] + 1;
        $response = $this->requestWithUser($commodity->user)->patchJson(route("home.commodities.update", [
            'commodity' => $commodity->id,
        ]), $data);
        $response->assertStatus(200);

        $newCommodity = $commodity->fresh();

        $this->assertEquals($commodity->width, $newCommodity->width);
        $this->assertEquals($commodity->height, $newCommodity->height);
        $this->assertEquals($commodity->length, $newCommodity->length);
        $this->assertEquals($commodity->weight, $newCommodity->weight);
    }

}
