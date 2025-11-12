<?php

namespace Tests\Console\Commands\Ones\Release\Acl;

use App\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\TestCase;

// @codingStandardsIgnoreStart
class AssignMenuesToRolesTest extends TestCase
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
    }

    /**
     * 测试权限导入命令正常执行
     */
    public function testCommandImportsPermissionsCorrectly()
    {
        $adminRoles = factory(AdminRole::class)->createMany([
            [
                'name' => '测试管理员角色菜单',
            ],
            [
                'name' => '测试管理员角色菜单2',
            ],
        ]);

        // 执行命令
        $this->artisan('one:release:acl:assign-menues-to-roles')
            ->expectsOutput('Menues assigned to roles successfully!')
            ->assertExitCode(0);


        /** @var AdminRole $role */
        foreach ($adminRoles as $role) {
            $this->assertNotEmpty($role->refresh()->menu_keys);
        }
    }
}
// @codingStandardsIgnoreEnd
