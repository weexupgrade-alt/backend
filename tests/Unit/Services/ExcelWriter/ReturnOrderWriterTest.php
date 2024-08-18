<?php

namespace Tests\Unit\Services\ExcelWriter;

use App\AdminUser;
use App\BackendTask;
use App\Commodity;
use App\OrderItem;
use App\ReturnOrder;
use App\Services\ExcelWriter\ReturnOrderWriter;
use App\User;
use Carbon\Carbon;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class ReturnOrderWriterTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试Host端退件订单的excel导出功能是否正常
     * @test
     * @group test-zpc
     * @group ExcelExport
     * @return void
     */
    public function testItHostCanWriteExcelForReturnOrder(): void
    {
        // mock user_panel 的pushUser方法
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('pushUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $adminUser = AdminUser::query()->first();
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('admin')->login($adminUser);

        // 创建测试数据
        /** @var ReturnOrder $returnOrder */
        $returnOrder = factory(ReturnOrder::class)->create([
            'orderId' => '123456789',
            'created_at' => Carbon::now()->subDays(),
            'warehouse_id' => $adminUser->default_warehouse,
        ]);
        // 创建退件订单对应的商品信息
        $commodity = factory(Commodity::class)->create([
            'SKU' => '7654321123',
            'barCode' => '123312123',
            'declareChineseName' => '测试商品',
            'user_id' => $returnOrder['user_id'],
        ]);
        // 创建记录商品数据的表的信息
        factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder['id'],
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        // 默认导出
        $response = $this->get('/admin/return-orders?exportExcel=true&token=' . $token . '&language=zh_CN');

        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 测试Host端退件订单的excel导出功能是否正常
     * @test
     * @group test-zpc
     * @group ExcelExport
     * @return void
     */
    public function testItHostCanWriteExcelForReturnOrder2(): void
    {
        // mock user_panel 的pushUser方法
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('pushUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $adminUser = AdminUser::query()->first();
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('admin')->login($adminUser);

        // 创建测试数据
        /** @var ReturnOrder $returnOrder */
        $returnOrder = factory(ReturnOrder::class)->create([
            'orderId' => '123456789',
            'created_at' => Carbon::now()->subDays(),
            'warehouse_id' => $adminUser->default_warehouse,
        ]);
        // 创建退件订单对应的商品信息
        $commodity = factory(Commodity::class)->create([
            'SKU' => '7654321123',
            'barCode' => '123312123',
            'declareChineseName' => '测试商品',
            'user_id' => $returnOrder['user_id'],
        ]);
        // 创建记录商品数据的表的信息
        factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder['id'],
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        // 附带条件导出
        $response = $this->get('/admin/return-orders?exportExcel=true&token=' .
            $token . '&queryUserId=' . $returnOrder['user_id']);
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }
}
