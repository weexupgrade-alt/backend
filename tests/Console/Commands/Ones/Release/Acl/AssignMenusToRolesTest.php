<?php

namespace Tests\Console\Commands\Ones\Release\Acl;

use App\AdminRole;
use App\AdminRoleMenu;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

// @codingStandardsIgnoreStart
class AssignMenusToRolesTest extends TestCase
{
    use RefreshDatabase;

    protected $testConfigPath;
    protected $originalConfigContent;

    /**
     * 测试前准备：备份原配置并创建测试配置
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试权限导入命令正常执行
     */
    public function testCommandImportsPermissionsCorrectly()
    {
       $menuData = config('admin_menus');
        $menuKeys = [];

        foreach ($menuData as $menu) {
            // 仅处理包含 children 的菜单项
            if (isset($menu['key'], $menu['children']) && is_array($menu['children'])) {
                $childKeys = array_column($menu['children'], 'key');
                $menuKeys[$menu['key']] = $childKeys;

                // 模拟 children 为空的情况
                if ('storage-management' == $menu['key']) {
                    $menuKeys[$menu['key']] = [];
                }
            }
        }

        $menuKeys = json_encode($menuKeys);
        $fileContent = <<<JSON
            [
                {
                    "role_id": 1,
                    "warehouse_menu_keys": [
                        {
                            "warehouse_id": 1,
                            "menu_keys": {$menuKeys}
                        },
                        {
                            "warehouse_id": 2,
                            "menu_keys": {$menuKeys}
                        }
                    ]
                },
                {
                    "role_id": 2,
                    "warehouse_menu_keys": [
                        {
                            "warehouse_id": 1,
                            "menu_keys": {$menuKeys}
                        },
                        {
                            "warehouse_id": 2,
                            "menu_keys": {$menuKeys}
                        }
                    ]
                }
            ]
        JSON;

        $filePath = base_path('assignMenusToRoles.json');
        file_put_contents($filePath, $fileContent);

        $adminRoles = AdminRole::query()->get();
        $warehouses = Warehouse::query()->get();

        // 执行命令
        $this->artisan('one:release:acl:assign-menus-to-roles')
            ->expectsQuestion('Please entry file path', 'assignMenusToRoles.json')
            ->assertExitCode(0);

        /** @var AdminRole $role */
        foreach ($adminRoles as $role) {
            foreach ($warehouses as $warehouse) {
                $this->assertEquals(1, AdminRoleMenu::query()
                    ->where('admin_role_id', $role->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->whereNotNull('menu_keys')
                    ->count()
                );
            }
        }

        // 删除测试文件
        if (file_exists($filePath)) {
            unlink($filePath);
        }
    }
}
// @codingStandardsIgnoreEnd
