<?php

namespace Http\Controllers\Admin\BulkScatteredPutAwayController;

use Tests\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\Unit\UnitTestCase;

class QueryTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testQuery()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.bulk-scattered.query';

        $response = $this->get(route($baseUrl, [
            'warehouseId' => '1',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('请填写barCode', $content['message']);

        $response = $this->get(route($baseUrl, [
            'barCode' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('请选择仓库', $content['message']);
    }
}
