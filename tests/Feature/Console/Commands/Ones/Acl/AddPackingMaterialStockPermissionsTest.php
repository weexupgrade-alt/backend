<?php

namespace Tests\Feature\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\AdminRolePermission;
use App\Console\Commands\Ones\Acl\AddPackingMaterialStockPermissions;
use App\Warehouse;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;

class AddPackingMaterialStockPermissionsTest extends FeatureTestCase
{
    /**
     * 测试将包材库存权限分配给指定角色（operation, operation manager, 超级管理）
     * @test
     */
    public function testHandleAddsPermissionsToTargetRoles()
    {
        // 1. 准备数据
        $warehouse = factory(Warehouse::class)->create(['active' => true]);

        // 创建目标角色
        $operationRole = factory(AdminRole::class)->create(['id' => 13, 'name' => 'OPERATION']);
        $managerRole = factory(AdminRole::class)->create(['id' => 12, 'name' => 'OPERATION_MANAGER']);
        $superAdminRole = AdminRole::query()->where('id', 1)->first();
        // 为目标角色创建一些基础权限，确保它们被视为有效角色
        foreach ([$operationRole, $managerRole, $superAdminRole] as $role) {
            AdminRolePermission::create([
                'role_id' => $role->id,
                'warehouse_id' => $warehouse->id,
                'group' => 'tools',
                'permission' => 'tools',
                'admin_attributes' => null,
                'attributes' => null,
                'effect' => 'allow',
                'ismenu' => true,
            ]);
        }

        // 2. 执行命令（保存模式）
        $exitCode = Artisan::call(AddPackingMaterialStockPermissions::class, [
            '--save' => 1
        ]);

        $this->assertEquals(0, $exitCode);

        // 3. 验证权限分配
        $targetRoles = [$operationRole, $managerRole, $superAdminRole];
        $permissionsToCheck = [
            'packing-material-stocks-index',
            'packing-material-stocks-change',
            'admin.packing-material-stocks.index',
            'admin.packing-material-stocks.change',
        ];

        foreach ($targetRoles as $role) {
            foreach ($permissionsToCheck as $permission) {
                $exists = AdminRolePermission::query()
                    ->where('role_id', $role->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->where('permission', $permission)
                    ->exists();
                
                $this->assertTrue($exists, "Role {$role->name} should have permission {$permission}");
            }
        }
    }
}
