<?php

namespace Http\Controllers\Admin\AdminPermissionsControllerTest;

use Tests\old\Unit\UnitTestCase;

class TreeTest extends UnitTestCase
{
    /**
     * @test
     * @return void
     */
    public function testTreeSuccess()
    {
        $response =  $this->adminSignIn()->get(route('admin.permissions.tree'));
        $response->assertOk();
        $response->assertSeeText('admin-users-index');
    }
}
