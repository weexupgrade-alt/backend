<?php

namespace Http\Controllers\Admin\SettingControllerTest;

use Tests\old\Unit\UnitTestCase;

class IndexTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndex()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.setting.index';

        $response = $this->get(route($baseUrl, [
            'key' => 'asd'
        ]));
        $response->assertOk();
    }
}
