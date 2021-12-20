<?php

namespace Tests\Feature\Commodity;

use App\Commodity;
use App\User;
use Faker\Factory;
use Tests\Feature\ZiptoTestCase;


/**
 * Class CommodityTest
 * @package Tests\Feature\commodity
 * 小包测试
 */
class CommodityTest extends ZiptoTestCase
{
    public $user;
    private $commodity;

    /**
     * 创建小包
     */
    public function testCreate()
    {
        $this->commodity = factory(Commodity::class)->make();
        $this->user = User::find($this->commodity->user_id);
        $this->faker = Factory::create();
        $response = $this->requestWithUser($this->user)->postJson("/home/commodities", $this->commodity->toArray());
        $response->assertSuccessful();
    }

}
