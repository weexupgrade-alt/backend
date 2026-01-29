<?php

namespace Http\Controllers\Admin\ShippingChannelsControllerTest;

use Tests\old\Unit\UnitTestCase;

class BatchQueryWarehouseChannelsTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testBatchQueryWarehouseChannels()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.shipping-channels.batch-query-warehouse-channels';

        $response = $this->get(route($baseUrl, [
            'warehouse_id' => '1'
        ]));
        $response->assertOk();
    }
}
