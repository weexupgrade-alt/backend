<?php

namespace Http\Controllers\Admin\AdminPermissionsControllerTest;

use App\Models\Acl\AdminPermission;
use App\Services\Global\SnowflakeService;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class UpdateTest extends UnitTestCase
{
    /**
     * 测试更新权限节点成功
     * @test
     * @return void
     */
    public function testUpdateSuccess()
    {
        $response =  $this->adminSignIn()->postJson(route('admin.permissions.store'), [
            'key' => 'test',
            'name' => '测试',
            'name_en' => 'test',
        ]);
        $response->assertOk();

        $permission = AdminPermission::query()->where('key', 'test')->first();
        $response =  $this->adminSignIn()->putJson(route('admin.permissions.update', ['permission' => $permission]), [
            'key' => 'test-update',
            'name' => '测试更新',
            'name_en' => 'test-update',
        ]);
        $response->assertOk();
        $this->assertDatabaseHas('admin_permissions', [
            'key' => 'test-update',
            'name' => '测试更新',
            'name_en' => 'test-update',
        ]);
    }

    /**
     * 测试更新子权限节点成功
     * @test
     * @return void
     */
    public function testUpdateChildSuccess()
    {
        // 先创建一个一级权限节点
        $this->adminSignIn()->postJson(route('admin.permissions.store'), [
            'key' => 'test',
            'name' => '测试',
            'name_en' => 'test',
        ]);

        // 再创建一个子权限节点
        $parent = AdminPermission::query()->where('key', 'test')->first();
        $response =  $this->adminSignIn()->postJson(route('admin.permissions.store'), [
            'key' => 'test-child',
            'name' => '测试子节点',
            'name_en' => 'test-child',
            'parent_id' => $parent->id,
            'depend_permissions' => ['test'],
            'values' => ['admin.test.test'],
        ]);

        $response->assertOk();

        // 更新子权限节点
        $child = AdminPermission::query()->where('key', 'test-child')->first();
        $response =  $this->adminSignIn()->putJson(route('admin.permissions.update', ['permission' => $child->id]), [
            'key' => 'test-child-update',
            'name' => '测试子节点更新',
            'name_en' => 'test-child-update',
            'parent_id' => $parent->id,
            'depend_permissions' => ['test'],
            'values' => ['admin.test.test'],
            'related_menus' => ['testMenu' => ['admin.test.test']],
        ]);
        $response->assertOk();
        $this->assertDatabaseHas('admin_permissions', [
            'key' => 'test-child-update',
            'name' => '测试子节点更新',
            'name_en' => 'test-child-update',
            'parent_id' => $parent->id,
        ]);
        $this->assertEquals(['testMenu' => ['admin.test.test']], $child->refresh()->related_menus);

        $response =  $this->adminSignIn()->putJson(route('admin.permissions.update', ['permission' => $child->id]), [
            'key' => 'test-child-update',
            'name' => '测试子节点更新',
            'name_en' => 'test-child-update',
            'parent_id' => $parent->id,
            'depend_permissions' => ['test'],
        ]);
        $response->assertStatus(400);

        $response->assertExactJson([
            'message' => 'values 字段是必须的当 parent id 是存在的',
            'code' => 400,
        ]);
    }

    /**
     * 测试更新权限节点-权限不存在
     * @test
     * @return void
     */
    public function testUpdatePermissionNotFound()
    {
        // 删除权限节点
        $response =  $this->adminSignIn()->putJson(route('admin.permissions.update', ['permission' => SnowflakeService::getInstance()->snowflake->id()]));

        $response->assertExactJson([
            'message' => '权限不存在',
            'code' => 400
        ]);
    }
}
// @codingStandardsIgnoreEnd
