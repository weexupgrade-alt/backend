<?php

namespace Feature\Admin;

use App\Http\Controllers\ReturnPlan\ReturnPlanEntriesController;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\Rules\SnowflakeId;
use App\User;
use App\WarehouseStorageBox;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class ReturnPlanEntriesStoragesControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user = User::query()->first();
    }

    /**
     * 校验 index 请求
     */
    public function testIndexRequest()
    {
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry-storage')
        );
        $response->assertOk();

        // groupByContainer 为 1 时，commodityId 为空
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry-storage', [
                'groupByContainer' => 1,
            ])
        );
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '商品ID必传',
        ]);

        // groupByContainer 为 1 时，commodityId 不为空
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry-storage', [
                'groupByContainer' => 1,
                'commodityId' => 1,
            ])
        );
        $response->assertOk();
    }

    /**
     * 校验 warehouseStorage 请求
     */
    public function testWarehouseStorageRequest()
    {
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry.tracking')
        );
        $response->assertOk();

        // warehouseId 为空
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry.tracking', [
                'warehouseId' => null,
            ])
        );
        $response->assertOk();

        // warehouseId 不为空
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry.tracking', [
                'warehouseId' => 1,
            ])
        );
        $response->assertOk();

        // storage_area 为 rack 时，container_id 为0
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry.tracking', [
                'storage_area' => 'rack',
                'container_id' => 0,
            ])
        );

        $response->assertStatus(400);

        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry.tracking', [
                'storage_area' => 'rack',
                'container_id' => -1,
            ])
        );

        $response->assertStatus(400);

        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry.tracking', [
                'storage_area' => 'rack',
                'container_id' => 'string',
            ])
        );

        $response->assertStatus(400);

        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry.tracking', [
                'storage_area' => 'rack',
                'container_id' => 1,
                'warehouseId' => 1,
            ])
        );

        $response->assertOk();
    }

    /**
     * 校验 deletePlan 请求
     *
     */
    public function testDeletePlanRequest()
    {
        // ids 为空
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry-tracking.delete'),
            [
                'ids' => '1,2,',
            ]
        );
        $response->assertStatus(400);

        // ids 为空
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry-tracking.delete'),
            [
                'ids' => '',
            ]
        );
        $response->assertStatus(400);
    }

    /**
     * 校验 changeBarcodePutAway 请求
     */
    public function testChangeBarcodePutAwayRequest()
    {
        // id 为空
        $response = $this->adminSignIn()->postJson(
            route('admin.return-plan-entry-errors.charge-barcode-put-away', [
                'id' => '',
            ]),
        );
        $response->assertStatus(400);

        // id 为非整数
        $response = $this->adminSignIn()->postJson(
            route(
                'admin.return-plan-entry-errors.charge-barcode-put-away',
                [
                    'id' => 'string',
                ]
            )
        );
        $response->assertStatus(400);

        $response = $this->adminSignIn()->postJson(
            route(
                'admin.return-plan-entry-errors.charge-barcode-put-away',
                [
                'id' => 1,
                'shelves_data' => [
                    [
                        'commodity_id' => 1,
                        'count' => 1,
                        'storage_area' => 'rack',
                        'maxcount' => 1,
                        'container_id' => 1,
                        'rack_id' => 1,
                    ],
                ],
                ]
            )
        );
        $response->assertStatus(404);
    }
}
