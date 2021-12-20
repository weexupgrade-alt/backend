<?php

namespace Tests\Feature\Commodity;

use App\Commodity;
use App\Models\UserPanel\User;
use App\WarehouseEntry;
use App\WarehousesStorage;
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
        $this->withoutExceptionHandling();
        $commodity = factory(Commodity::class)->create();
        $user = $commodity->user;

        //在用户面板中创建同一个用户，以便后面能顺利计费
        factory(User::class)->create([
            'id' => $user->id
        ]);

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
        $this->withoutExceptionHandling();
        //找到最新的头程
        $entry = WarehouseEntry::latest()->first();

        //读出这个头程的所有产品和数量，构造出上架要提交的信息
        $commodites = $entry->boxes->map(function ($box) {
            $boxid = $box['id'];
            return $box->items->map(function ($item) use ($boxid) {
                $item['boxid'] = $boxid;
                return $item;
            });
        })->flatten()->map(function ($item) {
            return [
                'id' => $item['commodity_id'],
                'count' => $item['count'],
                'unqualified_count' => 0,
                'boxid' => $item['boxid'],
            ];
        });

        $response = $this->requestWithAdmin()->postJson(route('admin.warehouse-entries.do-put-away'), [
            'id' => $entry->id,
            'commodities' => $commodites,
            'containerStandard' => null
        ]);

        //接口请求成功
        $response->assertSuccessful();

        //验证库存及上架时间
        $commodites->each(function ($commodity) {
            $container = WarehousesStorage::findContainer($commodity['id'], 1);
            $this->assertEquals($container->storageCommidty[0]['count'], $commodity['count']);
            $this->assertNotNull($container->storageCommidty[0]['put_on_at']);
            $this->assertGreaterThanOrEqual(0, time() - strtotime($container->storageCommidty[0]->put_on_at));
        });
    }
}
