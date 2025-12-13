<?php

namespace Tests\Unit\Http\Controllers\Admin;

use App\Models\Acl\AdminPermission;
use App\Services\Global\SnowflakeService;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class AdminPermissionsControllerTest extends FeatureTestCase
{
    use WithFaker;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
    }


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
    public function testUpdateWhenChild()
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
    public function testUpdateWhenPermissionNotFound()
    {
        // 删除权限节点
        $response =  $this->adminSignIn()->putJson(route('admin.permissions.update', ['permission' => SnowflakeService::getInstance()->snowflake->id()]));

        $response->assertExactJson([
            'message' => '权限不存在',
            'code' => 400
        ]);
    }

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
    public function testStoreWhenChild()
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
    public function testStoreWhenChildValuesIsNullSuccess()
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
    public function testDestroyWhenChild()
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
    public function testDestroyWhenPermissionNotFound()
    {
        // 删除权限节点
        $response =  $this->adminSignIn()->deleteJson(route('admin.permissions.destroy', ['permission' => SnowflakeService::getInstance()->snowflake->id()]));

        $response->assertExactJson([
            'message' => '权限不存在',
            'code' => 400
        ]);
    }
}
