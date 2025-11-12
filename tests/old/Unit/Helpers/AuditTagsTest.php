<?php

namespace Tests\old\Unit\Helpers;

use App\Helper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Tests\old\TestCase;

class AuditTagsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // 重置配置
        Config::set('app.audit_tags_requests', null);
    }

    /**
     * @group testGetCurrentRequestUUidAndUserAndRoleNameSetAndGetSame
     * @return void
     */
    public function testGetCurrentRequestUUidAndUserAndRoleNameSetAndGetSame()
    {
        // 模拟已认证用户
        $user = new \stdClass();
        $user->username = 'testUser';
        $user->role = new \stdClass();
        $user->role->name = 'testRole';
        Auth::shouldReceive('user')->andReturn($user);

        $testData = [
            'uuid' => \Illuminate\Support\Str::uuid(),
            'user_name' => $user->username,
            'role_name' => $user->role->name,
        ];
        // 设置值
        Helper::setCurrentRequestUUidAndUserAndRoleName($testData);
        //获取 设置的值
        $result = Helper::getCurrentRequestUUidAndUserAndRoleName();

        $this->assertEquals($testData['uuid'], $result['uuid']);
        $this->assertEquals($user->username, $result['user_name']);
        $this->assertEquals($user->role->name, $result['role_name']);
    }
}
