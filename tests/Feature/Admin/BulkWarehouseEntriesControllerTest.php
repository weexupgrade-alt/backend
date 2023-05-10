<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use App\AdminUser;
use App\BulkWarehouseEntry;
use App\WarehouseEntry;
use Carbon\Carbon;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\TestCase;

class BulkWarehouseEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /**
     * 大宗头程校验：卡车 + 非转运 批次，必填实到卡板数
     */
    public function testPutawayMustHaveArrived()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        // 先创建一个大宗入库单
        $bulkEntry = factory(BulkWarehouseEntry::class)->create([
            'state' => WarehouseEntry::STATE_CONFIRMED
        ]);


        $this->seed(AdminUserSeeder::class);
        $response = $this->adminSignIn()->post(route('admin.bulk-warehouse-entries.do-put-away'), [
            'id' => $bulkEntry->id,
            'isTruck' => true,
            'isTransport' => false,
        ]);
        $response->assertStatus(400);
        $response->assertSee('实到卡板数必填');
    }
}
