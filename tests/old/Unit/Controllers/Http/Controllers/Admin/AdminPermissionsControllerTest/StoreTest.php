<?php

namespace Http\Controllers\Admin\AdminPermissionsControllerTest;

use App\Models\Acl\AdminPermission;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class StoreTest extends UnitTestCase
{
    /**
     * 测试创建权限节点成功
     * @test
     * @return void
     */
    public function testStoreSuccess()
    {
        $response =  $this->adminSignIn()->postJson(route('admin.permissions.store'), [
            'key' => 'test',
            'name' => '测试',
            'name_en' => 'test',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('admin_permissions', [
            'key' => 'test',
            'name' => '测试',
            'name_en' => 'test',
        ]);
    }

    /**
     * 测试给一级权限创建子权限节点成功
     * @test
     * @return void
     */
    public function testStoreChildSuccess()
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
            'related_menus' => ['testMenu' => ['admin.test.test']],
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('admin_permissions', [
            'key' => 'test-child',
            'name' => '测试子节点',
            'name_en' => 'test-child',
            'parent_id' => $parent->id,
        ]);

        $res = AdminPermission::query()->where('key', 'test-child')->first();
        $this->assertEquals('admin.test.test', $res->values[0]);
        $this->assertEquals('test', $res->depend_permissions[0]);
        $this->assertEquals(['testMenu' => ['admin.test.test']], $res->related_menus);
    }

    /**
     * 测试给一级权限创建子权限节点, 子权限节点values为空
     * @test
     * @return void
     */
    public function testStoreChildValuesIsNullSuccess()
    {
        // 先创建一个一级权限节点
        $this->adminSignIn()->postJson(route('admin.permissions.store'), [
            'key' => 'test',
            'name' => '测试',
            'name_en' => 'test',
        ]);

        $parent = AdminPermission::query()->where('key', 'test')->first();
        $response =  $this->adminSignIn()->postJson(route('admin.permissions.store'), [
            'key' => 'test-child',
            'name' => '测试子节点',
            'name_en' => 'test-child',
            'parent_id' => $parent->id,
            'depend_permissions' => ['test'],
        ]);
        $response->assertStatus(400);

        $response->assertExactJson([
            'message' => 'values 字段是必须的当 parent id 是存在的',
            'code' => 400,
        ]);
    }
}
// @codingStandardsIgnoreEnd
