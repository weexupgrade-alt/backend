<?php

namespace Tests\Feature\Commodity;

use App\Commodity;
use App\WarehouseEntry;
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
        $commodity = factory(Commodity::class)->create();
        $response = $this->requestWithUser($commodity->user)->post("/home/warehouse-entries", [
            "data" => [
                "isOfficialShipper" => false,
                "entryType" => "express",
                "trackingNumber" => "12345",
                "boxes" => [[
                    "box_id" => 1,
                    "items" => [[
                        "id" => $commodity->id, // 用刚刚构建的小包产品创建头程
                        "count" => 88
                    ]]
                ]]
            ]
        ]);
        $response->assertSuccessful();
    }

    /**
     * 确认头程
     */
    public function testConfirmEntry()
    {
        //找到前面刚创建的头程
        $entry = WarehouseEntry::latest()->first();
        $response = $this->requestWithUser($entry->user)->patch(route('home.warehouse-entries.change-state', [
            'id' => $entry->id,
        ]), [
            'event' => 'confirm'
        ]);
        $response->assertSuccessful();
    }

    /**
     * 测试上架
     */
    public function testPutAway()
    {

    }
}
