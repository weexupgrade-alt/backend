<?php

namespace Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\old\Unit\UnitTestCase;

class TransferSearchTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testTransferSearch()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.storage-task.commodity-transfer-search';

        foreach (GeneralParameterValidationParamsTest::validateWarehouseIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'warehouse_id' => $value,
            ]));
            $response->assertStatus(400);
        }
    }
}
