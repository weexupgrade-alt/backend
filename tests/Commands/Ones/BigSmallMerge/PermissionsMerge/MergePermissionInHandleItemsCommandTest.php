<?php

namespace Tests\Commands\Ones\BigSmallMerge\PermissionsMerge;

use App\Commodity;
use App\DataScopePermission;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class MergePermissionInHandleItemsCommandTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 更新 handle_items 表中的 permission - 成功
     * @test
     * @group feature/commands
     */
    public function testUpdatedSuccess()
    {
        $needUpdates = [
            'admin.bulk-outbound-orders.users-access'               => 'admin.outbound-orders.users-access',
            'admin.bulk-outbound-orders.commodities-access'         => 'admin.outbound-orders.commodities-access',
            'admin.bulk-outbound-orders.bulk-commodities-access'    => 'admin.outbound-orders.commodities-access',
            'admin.bulk-warehouse-entries.commodities-access'       => 'admin.warehouse-entries.commodities-access',
            'admin.bulk-warehouse-entries.bulk-commodities-access'  => 'admin.warehouse-entries.commodities-access',
            'admin.bulk-warehouse-entries.users-access'             => 'admin.warehouse-entries.users-access',
            'admin.return-plan-entries.bulk-commodities-access'     => 'admin.return-plan-entries.commodities-access',
        ];

        foreach ($needUpdates as $oldPermission => $newPermission) {
            DataScopePermission::create([
                'permission' => $oldPermission,
                'handleable_id' => $this->faker()->randomNumber(),
                'handleable_type' => Commodity::class,
                'warehouse_id'  => 1,
            ]);
        }

        // 更新
        $this->artisan('ones:bulk-small-merge-permissions-merge-merge-permission-in-handle-items')->assertSuccessful();

        foreach ($needUpdates as $oldPermission => $newPermission) {
            $oldPermissionCountSql = "
                SELECT count(*) as totalcount from data_scope_permissions WHERE permission = '{$oldPermission}';
            ";
            $oldPermissionCount = DB::selectOne($oldPermissionCountSql);
            $this->assertEquals(0, $oldPermissionCount->totalcount);
        }
    }
}
