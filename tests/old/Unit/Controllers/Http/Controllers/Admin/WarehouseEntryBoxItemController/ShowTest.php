<?php

namespace Http\Controllers\Admin\WarehouseEntryBoxItemController;

use Tests\old\Unit\UnitTestCase;

class ShowTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShow()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-entry-box-items.show';

        $response = $this->get(route($baseUrl, [
            'warehouse_entry_box_item' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);
    }
}
