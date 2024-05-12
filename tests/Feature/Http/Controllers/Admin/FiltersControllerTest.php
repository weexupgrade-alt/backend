<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/FiltersController.php
 */
class FiltersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 接口支持的查询条件 - 列表
     * @test
     * @group feature/http/admin
     * @return void
     */
    public function testIndex()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                ['id' => 80000, 'status' => 'disabled', 'balance' => 100, 'credit' => 0, 'wallets' => []]
            ]);
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 100,
                'credit' => 0,
                'wallets' => [],
            ]);
        });
        $bodyList = [
            [
                'filterId' => 'users:1', // 客户信息列表
            ],
            [
                'filterId' => 'commodities:1', // 小包产品列表
            ],
            [
                'filterId' => 'warehouse-storages:1', // 小包出入库记录
            ],
            [
                'filterId' => 'warehouse-storages:2', // 库存查询
            ],
            [
                'filterId' => 'warehouse-entries:3', // 小包预报入库清单
            ],
            [
                'filterId' => 'outbound-orders:3', // 出库订单列表
            ],
            [
                'filterId' => 'outbound-orders:7', // 未扣费订单列表
            ],
            [
                'filterId' => 'outbound-orders-scan:0', // 产品拣货出库
            ],
            [
                'filterId' => 'bulk-order-batch:1', // 大宗拣货出库
            ],
            [
                'filterId' => 'return-orders:3', // 退件订单列表
            ],
            [
                'filterId' => 'bulk-commodities:6', // 大宗弃置订单列表
            ],
            [
                'filterId' => 'bulk-warehouse-storages:1', // 大宗储位管理
            ],
            [
                'filterId' => 'bulk-warehouse-entries:3', // 大宗头程入库管理
            ],
            [
                'filterId' => 'bulk-warehouse-storages:3', // 大宗库存列表
            ],
            [
                'filterId' => 'bulk-outbound-orders:3', // 大宗订单列表
            ],
            [
                'filterId' => 'bulk-commodities:1', // 大宗产品列表
            ],
            [
                'filterId' => 'support-tickets:1', // 工单列表
            ],
            [
                'filterId' => 'messages:0', // 站内消息列表
            ],
            [
                'filterId' => 'user-statements:1', // 金额流水列表
            ],
            [
                'filterId' => 'return-plan-entries:3', // 退仓入库清单
            ],
            [
                'filterId' => 'return-plan-entries:5', // 异常货物列表
            ],
            [
                'filterId' => 'commodity-discard:0', // 一件代发弃置订单列表
            ],
        ];

        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('GET', 'admin/get-filters', $body);
            $response->assertStatus(200);
        }
    }
}
