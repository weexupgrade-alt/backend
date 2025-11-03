<?php

namespace Tests\Console\Commands\Ones\Release\Acl;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use App\Models\Acl\AdminPermission;

// @codingStandardsIgnoreStart
class ImportAdminPermissionsToDatabaseTest extends TestCase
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

        $this->testConfigPath = base_path('config/admin_permissions.php');
        $this->originalConfigContent = File::get($this->testConfigPath);

        // 创建测试用权限配置
        $testConfig = [
            [
                'key' => 'test-accounts',
                'name' => '测试账号管理',
                'name_en' => 'Test Account Management',
                'children' => [
                    [
                        'key' => 'test-admin-users',
                        'name' => '测试管理员列表',
                        'name_en' => 'Test Admin List',
                        'values' => [
                            'admin.test-admin-users.index',
                            'admin.test-admin-users.show'
                        ],
                        'depend_permissions' => [
                            'test-admin-roles'
                        ],
                        'related_menus' => [
                            'system-setting' => [
                                'admin-users-setting',
                            ],
                        ],
                    ],
                    [
                        'key' => 'test-admin-roles',
                        'name' => '测试角色管理',
                        'name_en' => 'Test Role Management',
                        'values' => [
                            'admin.test-admin-roles.index'
                        ],
                    ]
                ]
            ]
        ];

        File::put($this->testConfigPath, '<?php return ' . var_export($testConfig, true) . ';');
    }

    /**
     * 测试后清理：恢复原配置文件
     */
    protected function tearDown(): void
    {
        File::put($this->testConfigPath, $this->originalConfigContent);
        parent::tearDown();
    }

    /**
     * 测试权限导入命令正常执行
     */
    public function testCommandImportsPermissionsCorrectly()
    {
        // 执行命令
        $this->artisan('one:release:acl:import-admin-permissions-to-database')
            ->expectsOutput('Permissions imported successfully!')
            ->assertExitCode(0);

        // 验证数据库记录
        $this->assertDatabaseCount('admin_permissions', 3); // 1个根节点 + 2个子节点

        // 验证根权限
        $rootPermission = AdminPermission::where('key', 'test-accounts')->first();
        $this->assertNotNull($rootPermission);
        $this->assertEquals('测试账号管理', $rootPermission->name);
        $this->assertEquals('Test Account Management', $rootPermission->name_en);
        $this->assertNull($rootPermission->parent_id);
        $this->assertEmpty($rootPermission->depend_permissions);

        // 验证子权限（管理员列表）
        $adminUsersPermission = AdminPermission::where('key', 'test-admin-users')->first();
        $this->assertNotNull($adminUsersPermission);
        $this->assertEquals($rootPermission->id, $adminUsersPermission->parent_id);
        $this->assertEquals([
            'admin.test-admin-users.index',
            'admin.test-admin-users.show'
        ], $adminUsersPermission->values);
        $this->assertEquals(['test-admin-roles'], $adminUsersPermission->depend_permissions);
        $this->assertEquals([
            'system-setting' => [
                'admin-users-setting',
            ],
        ], $adminUsersPermission->related_menus);

        // 验证子权限（角色管理）
        $rolesPermission = AdminPermission::where('key', 'test-admin-roles')->first();
        $this->assertNotNull($rolesPermission);
        $this->assertEquals($rootPermission->id, $rolesPermission->parent_id);
    }

    /**
     * 测试命令会先清空现有数据
     */
    public function testCommandTruncatesExistingPermissions()
    {
        // 预先创建测试数据
        AdminPermission::create([
            'key' => 'existing-permission',
            'name' => '现有权限',
            'name_en' => 'Existing Permission',
            'values' => [],
        ]);

        $this->assertDatabaseCount('admin_permissions', 1);

        // 执行导入命令
        $this->artisan('one:release:acl:import-admin-permissions-to-database');

        // 验证旧数据已被清空，只保留新导入的数据
        $this->assertDatabaseCount('admin_permissions', 3);
        $this->assertDatabaseMissing('admin_permissions', ['key' => 'existing-permission']);
    }
}
// @codingStandardsIgnoreEnd
