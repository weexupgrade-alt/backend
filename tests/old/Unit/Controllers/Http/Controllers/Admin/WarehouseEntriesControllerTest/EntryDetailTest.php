<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTests;

use App\InboundOrder;
use Tests\old\Unit\UnitTestCase;

class EntryDetailTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testEntryDetail()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.warehouse-entries.detail';
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->get(route($baseUrl, ['id' => $warehouseEntry->id]));
        $content = json_decode($response->content(), true);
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
