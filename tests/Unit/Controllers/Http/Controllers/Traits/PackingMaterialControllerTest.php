<?php

namespace Http\Controllers\Traits;

use Tests\Unit\UnitTestCase;

class PackingMaterialControllerTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testEdit()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.packing-materials.edit';

        $response = $this->get(route($baseUrl, [
            'packing_material' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('packing material 必须是个整数', $content['message']);

        $this->get(route($baseUrl, [
            'packing_material' => 1
        ]))->assertOk();
    }
}
