<?php

namespace Tests\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Console\Commands\Ones\Acl\AddRefreshItemCountPermissionsToAdminRole20250816;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class AddRefreshItemCountPermissionsToAdminRole20250816Test extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试给拥有待分拣列表权限的角色分配刷新订单商品数量权限
     * @test
     */
    public function testAddRefreshItemCountPermissions()
    {
        // 创建测试数据：角色、仓库、权限
        $warehouse = Warehouse::query()->where('active', operator: true)->first();
        
        $role = factory(AdminRole::class)->create([
            'name' => 'Test Role for Item Count',
        ]);

        // 创建角色权限记录 - 使用嵌套集合的正确方式
        $parentPermission = AdminRolePermission::create([
            'role_id' => $role->id,
            'warehouse_id' => $warehouse->id,
            'group' => 'outbound-orders-scan',
            'permission' => 'outbound-orders-scan',
            'admin_attributes' => null,
            'attributes' => null,
            'effect' => 'allow',
            'ismenu' => true,
        ]);

        $waitSortPermission = AdminRolePermission::create([
            'role_id' => $role->id,
            'warehouse_id' => $warehouse->id,
            'group' => 'outbound-orders-scan',
            'permission' => 'batch-outbound-orders-wait-sort',
            'admin_attributes' => null,
            'attributes' => null,
            'effect' => 'allow',
            'ismenu' => true,
        ]);
        $waitSortPermission->appendToNode($parentPermission)->save();

        $leafPermission = AdminRolePermission::create([
            'role_id' => $role->id,
            'warehouse_id' => $warehouse->id,
            'group' => 'outbound-orders-scan',
            'permission' => 'admin.batch-outbound-orders.wait-sort',
            'admin_attributes' => 'r.admin_rule.password_verify == 1',
            'attributes' => null,
            'effect' => 'allow',
            'ismenu' => false,
        ]);
        $leafPermission->appendToNode($waitSortPermission)->save();

        // 运行权限分配命令（不保存）
        $exitCode = Artisan::call(AddRefreshItemCountPermissionsToAdminRole20250816::class, [
            '--save' => 0
        ]);

        $this->assertEquals(0, $exitCode);

        // 运行权限分配命令（保存）
        $exitCode = Artisan::call(AddRefreshItemCountPermissionsToAdminRole20250816::class, [
            '--save' => 1
        ]);

        $this->assertEquals(0, $exitCode);

        // 验证权限已添加
        $refreshItemCountPermission = AdminRolePermission::query()
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('permission', 'batch-outbound-orders-refresh-item-count')
            ->first();
        
        $this->assertNotNull($refreshItemCountPermission, '应该创建 batch-outbound-orders-refresh-item-count 权限记录');

        $refreshItemCountChildPermission = AdminRolePermission::query()
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('permission', 'admin.batch-outbound-orders.refresh-item-count')
            ->first();

        $this->assertNotNull($refreshItemCountChildPermission, '应该创建 admin.batch-outbound-orders.refresh-item-count 权限记录');
    }

    /**
     * 测试没有待分拣列表权限的角色不会被分配权限
     * @test  
     */
    public function testRoleWithoutWaitSortPermissionNotAffected()
    {
        $warehouse = Warehouse::query()->where('active', true)->first();
        
        $role = factory(AdminRole::class)->create([
            'name' => 'Test Role Without Wait Sort',
        ]);

        // 创建非待分拣权限记录 - 使用嵌套集合的正确方式
        $parentPermission = AdminRolePermission::create([
            'role_id' => $role->id,
            'warehouse_id' => $warehouse->id,
            'group' => 'outbound-orders-scan',
            'permission' => 'outbound-orders-scan',
            'admin_attributes' => null,
            'attributes' => null,
            'effect' => 'allow',
            'ismenu' => true,
        ]);

        $indexPermission = AdminRolePermission::create([
            'role_id' => $role->id,
            'warehouse_id' => $warehouse->id,
            'group' => 'outbound-orders-scan',
            'permission' => 'batch-outbound-orders-index', // 不是 wait-sort 权限
            'admin_attributes' => null,
            'attributes' => null,
            'effect' => 'allow',
            'ismenu' => true,
        ]);
        $indexPermission->appendToNode($parentPermission)->save();

        $leafPermission = AdminRolePermission::create([
            'role_id' => $role->id,
            'warehouse_id' => $warehouse->id,
            'group' => 'outbound-orders-scan',
            'permission' => 'admin.batch-outbound-orders.index',
            'admin_attributes' => 'r.admin_rule.password_verify == 1',
            'attributes' => null,
            'effect' => 'allow',
            'ismenu' => false,
        ]);
        $leafPermission->appendToNode($indexPermission)->save();

        // 记录原始权限数量
        $originalPermissionCount = AdminRolePermission::query()
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->count();

        // 运行权限分配命令
        $exitCode = Artisan::call(AddRefreshItemCountPermissionsToAdminRole20250816::class, [
            '--save' => 1
        ]);

        $this->assertEquals(0, $exitCode);

        // 验证权限数量没有变化（因为没有待分拣权限）
        $currentPermissionCount = AdminRolePermission::query()
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->count();
            
        $this->assertEquals($originalPermissionCount, $currentPermissionCount);
        
        // 验证没有创建刷新权限
        $refreshItemCountPermission = AdminRolePermission::query()
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('permission', 'batch-outbound-orders-refresh-item-count')
            ->first();
            
        $this->assertNull($refreshItemCountPermission, '不应该创建 refresh-item-count 权限记录');
    }
}
// @codingStandardsIgnoreEnd