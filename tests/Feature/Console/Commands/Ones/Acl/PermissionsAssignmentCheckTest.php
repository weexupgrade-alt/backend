<?php

namespace Tests\Feature\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\AdminRolePermission;
use App\AdminUser;
use App\Helper;
use App\User;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\FeatureTestCase;

class PermissionsAssignmentCheckTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        AdminRolePermission::query()->forceDelete();
        AdminUser::query()->forceDelete();
        DB::table('rules')->delete();

        // 导入仓库数据
        $sql = file_get_contents('tests/Feature/Console/Commands/Ones/resources/warehouses_202401191711.sql');
        // $sql = file_get_contents('tests/Feature/Console/Commands/Ones/resources/stagingData/warehouses_202401231645.sql');
        DB::unprepared($sql);
        Warehouse::query()->where('id', '>', 2147483647)->forceDelete();

        // 导入管理员角色数据
        $sql = file_get_contents('tests/Feature/Console/Commands/Ones/resources/admin_roles_202401191709.sql');
        // $sql = file_get_contents('tests/Feature/Console/Commands/Ones/resources/stagingData/admin_roles_202401231644.sql');
        $adminRoles = $this->parseAdminRolesSql($sql);
        AdminRole::query()->forceDelete();
        DB::table('admin_roles')->insert($adminRoles);

        // 导入管理员数据
        $sql = file_get_contents('tests/Feature/Console/Commands/Ones/resources/admin_users_202401191710.sql');
        // $sql = file_get_contents('tests/Feature/Console/Commands/Ones/resources/stagingData/admin_users_202401231807.sql');
        DB::unprepared($sql);

        // 导入管理员角色权限
        $sql = file_get_contents('tests/Feature/Console/Commands/Ones/resources/admin_role_permissions_202402261717.sql');
        DB::unprepared($sql);

        try {
            // 导入权限策略
            // 插入时注释掉 database/migrations/2024_02_26_203441_add_default_rule_to_rules.php 中 `插入一条鉴权策略，避免策略表为空时程序报错` 的部分
            $sql = file_get_contents('tests/Feature/Console/Commands/Ones/resources/rules_202402261733.sql');
            DB::unprepared($sql);
        } catch (\Throwable $th) {
            throw new Exception(substr($th->getMessage(), 0, 500), 1);
        }

        // mock 一个用户，防止 404
        User::create([
            'username' => 'testUser',
            'email' => 'testUser@test.test',
            'password' => bcrypt('1234546'),
            'remember_token' => str_random(10),
            "mobile_country_code" => 86,
            "phone" => "13333333333",
            "mobile" => "13333333333",
            "address" => "13542",
            "default_warehouse" => 1
        ]);
    }

    private function parseAdminRolesSql(string $sql): array
    {
        preg_match_all(
            '/\(\s*(\d+),\'([^\']+)\',(NULL|\'[^\']*\'),.*?,\'([\d-]{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\',\'([\d-]{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\'\)/s',
            $sql,
            $matches,
            PREG_SET_ORDER
        );

        $adminRoles = [];
        foreach ($matches as $match) {
            $adminRoles[] = [
                'id' => (int)$match[1],
                'name' => $match[2],
                'description' => $match[3] === 'NULL' ? null : trim($match[3], "'"),
                'menu_keys' => '[]',
                'created_at' => $match[4],
                'updated_at' => $match[5],
            ];
        }

        return $adminRoles;
    }

    /**
     * 没有权限
     * @test
     * @group feature/commands
     */
    public function testHandleWhenNewAcl()
    {
        self::handelMsg('开始检查');

        // 获取所有 admin_permissions 配置中的权限
        $allRoute = Route::getRoutes();
        $permissions = \array_column(config('admin_permissions'), 'children');
        $permissions = \array_flatten($permissions);
        $routes = [];
        foreach ($permissions as $permission) {
            if (false !== \strpos($permission, 'admin.') && Route::has($permission)) {
                $route = $allRoute->getByName($permission);
                $routes[] = [
                    'method' => $route->methods()[0],
                    'url' => $route->uri(),
                    'pramters' => $route->parameterNames(),
                    'name' => $permission,
                ];
            }
        }

        // 仓库开启机器人支持
        Warehouse::query()->update([
            'has_robot_service' => true
        ]);

        // 查询已启用仓库
        $warehouses = Warehouse::query()
            ->where('active', true)
            ->where('id', '<', 2147483647)
            ->get();


        // 查询所有，非超级管理员角色
        $adminRoles = AdminRole::query()
            ->where('name', '<>', '超级管理')
            ->where('id', '<>', 1)
            ->get();

        foreach ($adminRoles as $adminRole) {
            // 每个角色查询一个管理员
            $adminUser = AdminUser::query()
                ->where('password_verify', 1)
                ->where('role_id', $adminRole->id)
                ->first();

            self::handelMsg($adminRole->id);

            if (!$adminUser) {
                continue;
            }

            // 按仓库检查
            foreach ($warehouses as $warehouse) {
                // 切换管理员默认仓库
                $adminUser->default_warehouse = $warehouse->id;
                $adminUser->save();

                // 检查每一个路由
                foreach ($routes as $route) {
                    // 构造路由传参
                    $data = [];
                    if (!empty($route['pramters'])) {
                        foreach ($route['pramters'] as $pramater) {
                            $data[$pramater] = \random_int(80000, 1000000);
                            if ('user' == $pramater) {
                                $data[$pramater] = 81000;
                            }
                        }
                    }

                    self::handelMsg(\json_encode($route));
                    $uri = \route($route['name'], $data);
                    self::handelMsg($uri);

                    // 预期结果
                    // 路由是否在管理员角色的权限列表
                    // 在，且 effect 未 allow，则预期结果为：允许
                    // 在，且 effect 未 deny，则预期结果为：拒绝
                    // 不在，则预期结果为：拒绝
                    $expected = '';
                    $rolePermission = AdminRolePermission::query()
                        ->where('role_id', $adminUser->role_id)
                        ->where('permission', $route['name'])
                        ->where('warehouse_id', $warehouse->id)
                        ->first();
                    if ($rolePermission && 'allow' == $rolePermission->effect) {
                        $expected = 'allow';
                    } else {
                        $expected = 'deny';
                    }

                    // 输出结果
                    $resultMsg = 'role:' . $adminUser->role_id . \PHP_EOL
                    . 'warehouse:' . $warehouse->id . \PHP_EOL
                    . 'adminUserName:' . $adminUser->id . ' - ' . $adminUser->username . \PHP_EOL
                    . 'permission:' . $route['name'] . \PHP_EOL
                    . 'expected:' . $expected . \PHP_EOL;

                    // 按照路由的 http 方法进行请求
                    switch ($route['method']) {
                        case 'GET':
                            $response = $this->adminSignIn($adminUser)->get($uri);
                            break;
                        case 'POST':
                            $response = $this->adminSignIn($adminUser)->post($uri);
                            break;
                        case 'PATCH':
                            $response = $this->adminSignIn($adminUser)->patch($uri);
                            break;
                        case 'PUT':
                            $response = $this->adminSignIn($adminUser)->put($uri);
                            break;
                        case 'DELETE':
                            $response = $this->adminSignIn($adminUser)->delete($uri);
                            break;

                        default:
                            $response = $this->adminSignIn($adminUser)->get($uri);
                            break;
                    }
                    self::handelMsg($response->getStatusCode());

                    // 实际验证结果
                    $actual = '';
                    // 状态码为 409,422 时可能没有权限
                    if (\in_array($response->getStatusCode(), [422, 409])) {
                        $content = $response->getContent();
                        self::handelMsg($content);
                        $contentArray = \json_decode($content, true);

                        // 状态码为 422 且，message 为「无权限，操作被拒绝，请联系管理员。」
                        if (
                            isset($contentArray['message'])
                            && '无权限，操作被拒绝，请联系管理员。' == $contentArray['message']
                            || 409 == $response->getStatusCode()
                        ) {
                            self::handelMsg('拒绝');
                            $actual = 'deny';
                        } else {
                            self::handelMsg('允许');
                            $actual = 'allow';
                        }
                    } else {
                        self::handelMsg('允许');
                        $actual = 'allow';
                    }
                    $resultMsg .= 'actual:' . $actual . \PHP_EOL;

                    if ($actual == $expected) {
                        self::handelMsg(
                            $resultMsg . '符合预期' . \PHP_EOL
                        );
                    } else {
                        self::handelMsg(
                            $resultMsg . '不符合预期' . \PHP_EOL
                        );
                    }
                }
            }
        }
    }

    private static function handelMsg(string $msg)
    {
        echo $msg . \PHP_EOL;
        Helper::WriteLog('new-acl-migrate-check', $msg);
        // Helper::WriteLog('staging-new-acl-migrate-check', $msg);
    }
}
