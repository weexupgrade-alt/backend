<?php

namespace Tests\Commands\Manuals\Permissions;

use App\User;
use App\UserEmployee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class UpdateRolePermissionsTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    /**
     * 模拟特殊情况
     */
    public function testUpdatePermissionSuccess()
    {
        $this->mockUserPanel([]);
        $user = User::query()->firstOrCreate(
            ['id' => 80000],
            factory(User::class)->raw(['id' => 80000])
        );
        $testEmployeeRole = UserEmployee::create([
            'user_id' => $user->id,
            'username' => $this->faker->word(),
            'password' => $this->faker->word(),
            'name' => $this->faker->word(),
            'permissions' => [
                "messages" => [
                    "home.messages.index", // 原有的保留
                    "home.messages.mark-all-as-read,home.messages.read-all-new", // 缺少的更新
                    "home.messages.nonexist" // 不存在的移除
                ],
                "skipthis" => [ // 不存在的跳过
                    "home.messages.index"
                ]
            ]
        ]);
        $this->artisan('manuals:permissions:update-role-permissions')->assertSuccessful();
        $this->assertJsonStringEqualsJsonString(json_encode([
            'messages' => [
                'home.messages.index',
                'home.messages.mark-all-as-read,home.messages.read-all-new,home.messages.read-all,home.messages.read-all-batch'
            ],
            "skipthis" => [
                "home.messages.index"
            ]
        ]), UserEmployee::find($testEmployeeRole->id)->getRawOriginal('permissions'));
    }
    /**
     * 模拟重复权限情况
     */
    public function testUpdateDuplicatePermissionSuccess()
    {
        $this->mockUserPanel([]);
        $user = User::query()->firstOrCreate(
            ['id' => 80000],
            factory(User::class)->raw(['id' => 80000])
        );
        $employeePermission = [
            "bulk-warehouse-entries" => [
                "bulk.warehouse-entries.store,bulk.warehouse-entries.create,bulk.commodities.index",
                "bulk.warehouse-entries.create,bulk.warehouse-entries.batch-store,bulk.commodities.index",
                "bulk.commodities.index,bulk.warehouse-entries.update,bulk.warehouse-entries.edit"
            ]
        ];
        $testEmployeeRole = UserEmployee::create([
            'user_id' => $user->id,
            'username' => $this->faker->word(),
            'password' => $this->faker->word(),
            'name' => $this->faker->word(),
            'permissions' => $employeePermission
        ]);
        $this->artisan('manuals:permissions:update-role-permissions')->assertSuccessful();
        $this->assertJsonStringEqualsJsonString(
            json_encode($employeePermission),
            UserEmployee::find($testEmployeeRole->id)->getRawOriginal('permissions')
        );
    }
}
