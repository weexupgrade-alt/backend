<?php

namespace Tests\Feature\commodity;

use App\Commodity;
use App\User;
use Faker\Factory;
use Tests\TestCase;


/**
 * Class CommodityTest
 * @package Tests\Feature\commodity
 * 小包测试
 */
class CommodityTest extends TestCase
{
    private $user;
    private $faker;
    private $commodity;


    protected function setUp(): void
    {
        parent::setUp();
        //构建一个小包，但还没写入数据
        $this->commodity = factory(Commodity::class)->make();

        $this->user = User::find($this->commodity->user_id);
        $this->faker = Factory::create();
    }


    /**
     * 创建小包
     */
    public function testCreate()
    {
        $token = auth()->login($this->user);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ])->postJson("/home/commodities", $this->commodity->toArray());
        $response->assertStatus(200);
    }



    /**
     * 测试上架
     */
}
