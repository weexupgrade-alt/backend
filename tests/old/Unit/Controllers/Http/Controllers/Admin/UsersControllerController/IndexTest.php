<?php

namespace Http\Controllers\Admin\UsersControllerController;

use App\AdminUser;
use App\Models\Acl\WarehouseUser;
use App\User;
use Database\Seeders\TestingSeeder;
use Lauthz\Facades\Enforcer;
use Tests\old\FeatureTestCase;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;

// @codingStandardsIgnoreStart
class IndexTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndexTest()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.users.index';

        $url = route($baseUrl, [
            'currency' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 currency 是无效的', $content['message']);

        $url = route($baseUrl, [
            'userId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'userId' => '1',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 的最小长度为 80000 位', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $url = route($baseUrl, [
                'queryDateRange' => $key
            ]);
            $resposne = $this->get($url);
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }
    }

    /**
     * 客户列表按仓库区分数据
     * @test
     * @return void
     */
    public function testIndexSuccess()
    {
        // 使用普通管理员
        $adminUser = AdminUser::query()->find(2);
        $warehouseId = $adminUser->default_warehouse;

        $user1 = factory(User::class)->create();

        $user2 = factory(User::class)->create();

        WarehouseUser::createWarehouseUserRelation($warehouseId, $user1->id);

        // 给管理员分配角色
        Enforcer::addRoleForUser((string)$adminUser->id, 'r_' . $adminUser->role_id);

        // 给管理员分配客户列表权限
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.users.index',
            'r.admin_rule.password_verify == 1',
            'allow'
        );

        $this->adminSignIn($adminUser);
        $baseUrl = 'admin.users.index';

        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(200);

        $response->assertSee($user1->id);
        $response->assertDontSee($user2->id);

        // 给管理员分配「完整数据访问」权限，可以看到所有仓库的客户
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.users.full-access',
            'allow'
        );

        $this->adminSignIn($adminUser);
        $baseUrl = 'admin.users.index';

        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(200);

        $response->assertSee($user1->id);
        $response->assertSee($user2->id);
    }
}
// @codingStandardsIgnoreEnd
