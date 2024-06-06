<?php

namespace Tests\Feature\Admin;

use Tests\FeatureTestCase;

class MobileControllerTest extends FeatureTestCase
{
    /**
     * 获取移动端最新版本
     * @group Mobile
     */
    public function testGetLatestVersionSuccess()
    {
        // 获取配置的移动端最新版本的版本号和下载地址
        $data = config('mobile.releases.latest');
        $this->get(route('mobile.get-latest-version'))
        ->assertStatus(200)
        ->assertJson([
            'data' => $data,
            'code' => 200,
            'message' => '操作成功',
        ]);
    }
}
