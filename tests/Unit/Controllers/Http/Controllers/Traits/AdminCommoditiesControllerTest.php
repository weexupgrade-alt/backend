<?php

namespace Http\Controllers\Traits;

use Tests\Unit\UnitTestCase;

class AdminCommoditiesControllerTest extends UnitTestCase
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
        $baseUrl = 'admin.commodities.show';
        $url = route($baseUrl, [
            'commodity' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'commodity' => 1,
            'warehouseId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndex()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.commodities.index';

        $url = route($baseUrl, [
            'categoryId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('category id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'isEnabled' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 is enabled 是无效的', $content['message']);

        $url = route($baseUrl, [
            'exportExcel' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        $url = route($baseUrl, [
            'exportExcel' => 'true',
            'isEnabled' => true,
        ]);
        $response = $this->get($url);
        $response->assertOk();

        $url = route($baseUrl, [
            'userId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'warehouseId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);
    }
}
