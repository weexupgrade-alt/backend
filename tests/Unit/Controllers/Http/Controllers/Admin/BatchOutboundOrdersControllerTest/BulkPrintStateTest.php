<?php

namespace Http\Controllers\Admin\BatchOutboundOrdersControllerTest;

use Tests\Unit\UnitTestCase;

class BulkPrintStateTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function bulkprintStateTest()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.batch-outbound-orders.bulk-print-state';

        $response = $this->get(route($baseUrl));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('批次ID为空，无法查询', $content['message']);

        $response = $this->get(route($baseUrl, [
            'id' => 'zpc'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('批次ID 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('批次ID 不能小于1', $content['message']);
    }
}
