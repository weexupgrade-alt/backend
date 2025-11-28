<?php

namespace Http\Controllers\Admin\AdminPermissionsControllerTest;

use App\Models\Acl\AdminPermission;
use App\Services\Global\SnowflakeService;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class DestroyTest extends UnitTestCase
{
    /**
     * 测试删除权限节点成功
     * @test
     * @return void
     */
    public function testDestroySuccess()
    {
        $response =  $this->adminSignIn()->postJson(route('admin.permissions.store'), [
            'key' => 'test',
            'name' => '测试',
            'name_en' => 'test',
        ]);
        $response->assertOk();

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

        // 删除权限节点
        $permission = AdminPermission::query()->where('key', 'test')->first();
        $response =  $this->adminSignIn()->deleteJson(route('admin.permissions.destroy', ['permission' => $permission->id]));
        $response->assertOk();
        $this->assertDatabaseMissing('admin_permissions', [
            'key' => 'test',
            'name' => '测试',
            'name_en' => 'test',
            'deleted_at' => null,
        ]);

        // 检查子权限节点是否被级联删除
        $this->assertDatabaseMissing('admin_permissions', [
            'key' => 'test-child',
            'name' => '测试子节点',
            'name_en' => 'test-child',
            'deleted_at' => null,
            'parent_id' => $parent->id,
        ]);
    }

    /**
     * 测试删除子权限节点成功
     * @test
     * @return void
     */
    public function testDestroyChildSuccess()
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

        // 删除子权限节点
        $child = AdminPermission::query()->where('key', 'test-child')->first();
        $response =  $this->adminSignIn()->deleteJson(route('admin.permissions.destroy', ['permission' => $child->id]));
        $response->assertOk();
        $this->assertDatabaseMissing('admin_permissions', [
            'key' => 'test-child',
            'name' => '测试子节点',
            'name_en' => 'test-child',
            'deleted_at' => null,
            'parent_id' => $parent->id,
        ]);
    }

    /**
     * 测试删除权限节点-权限不存在
     * @test
     * @return void
     */
    public function testDestroyPermissionNotFound()
    {
        // 删除权限节点
        $response =  $this->adminSignIn()->deleteJson(route('admin.permissions.destroy', ['permission' => SnowflakeService::getInstance()->snowflake->id()]));

        $response->assertExactJson([
            'message' => '权限不存在',
            'code' => 400
        ]);
    }
}
// @codingStandardsIgnoreEnd
