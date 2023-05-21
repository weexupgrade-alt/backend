<?php

namespace Tests\Feature\Admin;

use App\BulkWarehouseEntry;
use App\WarehouseEntry;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use App\BulkCommodity;
use App\User;
use Database\Seeders\TestingSeeder;


class BulkWarehouseEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();

        $this->user = $user;
        factory(BulkCommodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'rem',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'et',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'ea',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'blanditiis',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aliquam',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'mollitia',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aut',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga1',
                'state' => 'disabled',
            ]
        ]);
    }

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

    /**
     * 查询大宗库存 - 成功
     * @test
     * @group feature/admin
     */
    public function testGetBulkWarehouseCommoditiesSuccess()
    {
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'barCode'       => 'fuga',
                'categoryId'    => 1,
                'isEnabled'     => true,
                'warehouseId'   => 1,
                'userId'        => $this->user->id,
            ])
        );

        $response->assertStatus(200);
    }
}
