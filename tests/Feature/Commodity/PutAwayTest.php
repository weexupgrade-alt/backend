<?php

namespace Tests\Feature\Commodity;

use App\Commodity;
use Tests\Feature\ZiptoTestCase;

/**
 * 小包上架测试
 */
class PutAwayTest extends ZiptoTestCase
{
    private $commodity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->commodity = factory(Commodity::class)->create();
    }

    /**
     * 测试创建头程
     */
    public function testCreateEntry()
    {
        $response = $this->requestWithUser()->post("/home/warehouse-entries", [
            "data" => [
                "isOfficialShipper" => false,
                "entryType" => "express",
                "trackingNumber" => "12345",
                "boxes" => [[
                    "box_id" => 1,
                    "items" => [[
                        "id" => $this->commodity->id, // 用刚刚构建的小包产品去上架
                        "count" => 88
                    ]]
                ]]
            ]
        ]);
        $response->assertStatus(200);
    }


    /**
     * 确认头程
     */
    public function testConfirmEntry()
    {

    }

    /**
     * 测试上架
     */
    public function testPutAway()
    {

    }
}
