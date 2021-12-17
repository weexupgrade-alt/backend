<?php

namespace Tests\Feature\commodity;

use Tests\Feature\ZiptoTestCase;

/**
 * 小包上架测试
 */
class PutAwayTest extends ZiptoTestCase
{
    /**
     * 测试创建头程
     */
    public function testCreateEntry()
    {
        $this->postJson("/home/warehouse-entries", [
            "data" => [
                "isOfficialShipper" => false,
                "entryType" => "express",
                "trackingNumber" => "12345",
                "boxes" => [
                    "box_id" => 1,
                    "items" => ["id" => 3407, "count" => 88]
                ]
            ]
        ]);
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
