<?php

namespace Http\Controllers\Traits;

use App\WarehouseEntry;
use Tests\Unit\UnitTestCase;

class AdminWarehouseEntriesControllerTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testSearch()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.warehouse-entries.search';
        $order = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);

        $url = route($baseUrl, [
           'id' => $order->entryId,
        ]);
        $response = $this->get($url);
        $response->assertStatus(422);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @group api-params-validate-query-temp
     * @return void
     */
    public function testPrint(): void
    {
        $this->adminSignIn();

        $baseUrl = 'admin.warehouse-entries.print';
        $warehouseEntry = factory(WarehouseEntry::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->get(route($baseUrl, ['id' => $warehouseEntry->id]));
        $response->assertOk();

        $response = $this->get(route($baseUrl, ['id' => 'asdasd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, ['id' => '-2']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }
}
