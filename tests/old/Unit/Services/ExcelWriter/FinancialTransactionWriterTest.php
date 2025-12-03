<?php

namespace Tests\Unit\Services\ExcelWriter;

use App\AdminUser;
use App\BackendTask;
use App\Models\FinancialTransaction;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

class FinancialTransactionWriterTest extends FeatureTestCase
{
    // use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试Host端财务交易的excel导出功能是否正常
     * @test
     * @group test-financial
     * @group ExcelExport
     * @return void
     */
    public function testItHostCanWriteExcelForFinancialTransaction(): void
    {
        // mock user_panel 的方法
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('pushUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
                'balance' => '0.00',
                'credit' => '0.00',
                'status' => 'normal',
            ]);
        });

        $adminUser = AdminUser::query()->first();
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('admin')->login($adminUser);

        // 创建测试用户
        $user = factory(User::class)->create();

        // 创建测试数据 - 虚拟充值
        factory(FinancialTransaction::class)->state('virtual_recharge')->create([
            'user_id' => $user->id,
            'admin_id' => $adminUser->id,
            'currency' => 'USD',
            'amount' => 100.50,
            'state' => FinancialTransaction::STATE_FINISHED,
            'charged_at' => Carbon::now()->addDays(1),
            'created_at' => Carbon::now()->subDays(1),
        ]);

        // 创建测试数据 - 额外扣费
        factory(FinancialTransaction::class)->state('surcharge')->create([
            'user_id' => $user->id,
            'admin_id' => $adminUser->id,
            'currency' => 'USD',
            'amount' => 50.25,
            'state' => FinancialTransaction::STATE_PENDING_REVIEW,
            'created_at' => Carbon::now()->subDays(2),
        ]);

        // 创建测试数据 - 返款
        factory(FinancialTransaction::class)->state('refund')->create([
            'user_id' => $user->id,
            'admin_id' => $adminUser->id,
            'currency' => 'CAD',
            'amount' => 75.00,
            'state' => FinancialTransaction::STATE_DRAFT,
            'created_at' => Carbon::now()->subDays(3),
        ]);

        // 默认导出
        $response = $this->get('/admin/financial-transactions?exportExcel=true&token=' . $token . '&language=zh_CN');

        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 测试Host端财务交易带条件的excel导出功能是否正常
     * @test
     * @group test-financial
     * @group ExcelExport
     * @return void
     */
    public function testItHostCanWriteExcelForFinancialTransactionWithConditions(): void
    {
        // mock user_panel 的方法
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('pushUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
                'balance' => '0.00',
                'credit' => '0.00',
                'status' => 'normal',
            ]);
        });

        $adminUser = AdminUser::query()->first();
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('admin')->login($adminUser);

        // 创建测试用户
        $user = factory(User::class)->create();

        // 创建测试数据 - 虚拟充值
        $transaction = factory(FinancialTransaction::class)->state('virtual_recharge')->create([
            'user_id' => $user->id,
            'admin_id' => $adminUser->id,
            'currency' => 'USD',
            'amount' => 200.00,
            'state' => FinancialTransaction::STATE_FINISHED,
            'charged_at' => Carbon::now()->addDays(1),
            'created_at' => Carbon::now()->subDays(1),
        ]);

        // 附带条件导出 - 按用户ID查询
        $response = $this->get('/admin/financial-transactions?exportExcel=true&token=' .
            $token . '&queryUserId=' . $user->id);
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 测试Host端财务交易按类型筛选的excel导出功能是否正常
     * @test
     * @group test-financial
     * @group ExcelExport
     * @return void
     */
    public function testItHostCanWriteExcelForFinancialTransactionByType(): void
    {
        // mock user_panel 的方法
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('pushUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
                'balance' => '0.00',
                'credit' => '0.00',
                'status' => 'normal',
            ]);
        });

        $adminUser = AdminUser::query()->first();
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('admin')->login($adminUser);

        // 创建测试用户
        $user = factory(User::class)->create();

        // 创建测试数据 - 额外扣费
        factory(FinancialTransaction::class)->state('surcharge')->create([
            'user_id' => $user->id,
            'admin_id' => $adminUser->id,
            'currency' => 'USD',
            'amount' => 150.00,
            'state' => FinancialTransaction::STATE_PENDING_REVIEW,
            'created_at' => Carbon::now()->subDays(1),
        ]);

        // 附带条件导出 - 按类型查询
        $response = $this->get('/admin/financial-transactions?exportExcel=true&token=' .
            $token . '&queryType=' . FinancialTransaction::TYPE_SURCHARGE);
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 测试Host端财务交易按状态筛选的excel导出功能是否正常
     * @test
     * @group test-financial
     * @group ExcelExport
     * @return void
     */
    public function testItHostCanWriteExcelForFinancialTransactionByState(): void
    {
        // mock user_panel 的方法
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('pushUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getUser')->andReturn([
                'id' => 80000,
                'name' => 'test',
                'email' => '',
                'balance' => '0.00',
                'credit' => '0.00',
                'status' => 'normal',
            ]);
        });

        $adminUser = AdminUser::query()->first();
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         */
        $token = auth('admin')->login($adminUser);

        // 创建测试用户
        $user = factory(User::class)->create();

        // 创建测试数据 - 已完成状态
        factory(FinancialTransaction::class)->state('finished')->create([
            'user_id' => $user->id,
            'admin_id' => $adminUser->id,
            'currency' => 'USD',
            'amount' => 300.00,
            'type' => FinancialTransaction::TYPE_VIRTUAL_RECHARGE,
            'charged_at' => Carbon::now()->addDays(1),
            'created_at' => Carbon::now()->subDays(1),
        ]);

        // 附带条件导出 - 按状态查询
        $response = $this->get('/admin/financial-transactions?exportExcel=true&token=' .
            $token . '&queryState=' . FinancialTransaction::STATE_FINISHED);
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }
}
