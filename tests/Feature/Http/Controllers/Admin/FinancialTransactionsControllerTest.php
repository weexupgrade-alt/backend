<?php

//@codingStandardsIgnoreStart
namespace Tests\Feature\Http\Controllers\Admin;

use App\Models\FinancialTransaction;
use Tests\FeatureTestCase;
use App\User;
use App\AdminUser;
use Lauthz\Facades\Enforcer;
use Illuminate\Http\UploadedFile;
use Carbon\Carbon;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReservationController.php
 */
class FinancialTransactionsControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([], [
            'surcharge' => [],
            'virtualRecharge' => [],
            'refund' => []
        ]);
    }

    /**
     * 测试财务交易列表
     * @return void
     */
    public function testIndex()
    {
        factory(User::class)->create(
            ['id' => 80001]
        );
        // 创建不同类型和状态的测试数据
        $refundTransaction = factory(FinancialTransaction::class)->state('refund')->create([
            'user_id' => 80001,
            'currency' => 'USD',
            'amount' => 100.50,
            'state' => FinancialTransaction::STATE_DRAFT
        ]);

        $surchargeTransaction = factory(FinancialTransaction::class)->state('surcharge')->create([
            'user_id' => 80002,
            'currency' => 'CAD',
            'amount' => 50.25,
            'state' => FinancialTransaction::STATE_FINISHED
        ]);

        $virtualRechargeTransaction = factory(FinancialTransaction::class)->state('virtual_recharge')->create([
            'user_id' => 80003,
            'currency' => 'USD',
            'amount' => 200.00,
            'state' => FinancialTransaction::STATE_PENDING_REVIEW
        ]);

        // 创建一个已删除的交易
        $deletedTransaction = factory(FinancialTransaction::class)->create();
        $deletedTransaction->delete();

        // 测试基本列表查询
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions');
        $response->assertStatus(200);
        $response->assertJsonStructure(['data', 'meta', 'code']);
        $response->assertJsonStructure([
            'data' => [
                'data' => [
                    '*' => [
                        'id',
                        'user_id',
                        'type',
                        'currency',
                        'amount',
                        'state',
                        'created_at',
                        'updated_at'
                    ]
                ]
            ]
        ]);

        // 验证返回的数据包含创建的交易（不包括已删除的）
        $responseData = $response->json('data.data');
        $this->assertCount(3, $responseData);

        // 测试按用户ID查询
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'queryUserId' => 80001
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertCount(1, $responseData);
        $this->assertEquals(80001, $responseData[0]['user_id']);

        // 测试按交易类型查询
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'queryType' => FinancialTransaction::TYPE_REFUND
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertGreaterThanOrEqual(1, count($responseData));
        foreach ($responseData as $transaction) {
            $this->assertEquals(FinancialTransaction::TYPE_REFUND, $transaction['type']);
        }

        // 测试按状态查询
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'queryState' => FinancialTransaction::STATE_DRAFT
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertGreaterThanOrEqual(1, count($responseData));
        foreach ($responseData as $transaction) {
            $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction['state']);
        }

        // 测试按货币类型查询
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'currency' => 'USD'
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertGreaterThanOrEqual(1, count($responseData));
        foreach ($responseData as $transaction) {
            $this->assertEquals('USD', $transaction['currency']);
        }

        // 测试查询已删除的交易
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'state' => 'deleted'
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertGreaterThanOrEqual(1, count($responseData));

        // 测试按交易ID查询
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'queryTransactionId' => $refundTransaction->transactionId
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertCount(1, $responseData);
        $this->assertEquals($refundTransaction->transactionId, $responseData[0]['transactionId']);

        // 测试按日期范围查询
        $today = now()->format('Y-m-d');
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'queryDateRange' => $today . ' - ' . $today
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertGreaterThanOrEqual(3, count($responseData));

        // 测试分页功能
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'perPage' => 2
        ]);
        $response->assertStatus(200);
        $this->assertEquals(2, $response->json('data.per_page'));
        $this->assertLessThanOrEqual(2, count($response->json('data.data')));

        // 测试多个交易ID查询
        $transactionIds = $refundTransaction->transactionId . ',' . $surchargeTransaction->transactionId;
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'queryTransactionId' => $transactionIds
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertCount(2, $responseData);

        // 测试按创建者查询
        $admin = auth('admin')->user();
        // 创建一个由当前管理员创建的交易
        $creatorTransaction = factory(FinancialTransaction::class)->create([
            'admin_id' => $admin->id
        ]);
        
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'creator' => $admin->username
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        $this->assertGreaterThanOrEqual(1, count($responseData));

        // 测试按审核金额范围查询
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'reviewAmount' => 0
        ]);
        $response->assertStatus(200);

        // 测试返款类型的特殊查询（使用 _refund 后缀）
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'queryType' => 'special_refund'
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data.data');
        foreach ($responseData as $transaction) {
            $this->assertEquals(FinancialTransaction::TYPE_REFUND, $transaction['type']);
            $this->assertEquals('special_refund', $transaction['refund_type']);
        }
    }

    /**
     * 测试显示单个财务交易
     * @return void
     */
    public function testShow()
    {
        $transaction = factory(FinancialTransaction::class)->create();

        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions/' . $transaction->id);
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'id',
                'user_id',
                'type',
                'currency',
                'amount',
                'state'
            ]
        ]);
    }

    /**
     * 测试显示不存在的财务交易
     * @return void
     */
    public function testShowNotFound()
    {
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions/999999');
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '未找到记录',
        ]);
    }

    /**
     * 测试编辑财务交易
     * @return void
     */
    public function testEdit()
    {
        $transaction = factory(FinancialTransaction::class)->state('draft')->create();

        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions/' . $transaction->id . '/edit');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'id',
                'user_id',
                'type',
                'currency',
                'amount',
                'state'
            ]
        ]);
    }

    /**
     * 测试更新财务交易（包含新字段）
     * @return void
     */
    public function testUpdate()
    {
        $transaction = factory(FinancialTransaction::class)->state('virtual_recharge')->create();
        $updateData = $transaction->toArray();
        $updateData['remark'] = 'Updated remark';
        $updateData['amount'] = 100.50;
        $updateData['refund_dimension'] = 'warehouse';
        $updateData['refund_warehouse_id'] = 2;
        $updateData['refund_inbound_orders'] = 'IB003';

        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $transaction->id, $updateData);
        $response->assertStatus(200);

        $transaction->refresh();
        $this->assertEquals('Updated remark', $transaction->remark);
        $this->assertEquals(100.50, $transaction->amount);
    }

    /**
     * 测试更新财务交易（包含新字段）
     * @return void
     */
    public function testUpdateWhenConfirm()
    {
        $transaction = factory(FinancialTransaction::class)->state('virtual_recharge')->create();
        $updateData = $transaction->toArray();
        $updateData['remark'] = 'Updated remark';
        $updateData['amount'] = 100.50;
        $updateData['refund_dimension'] = 'warehouse';
        $updateData['refund_warehouse_id'] = 2;
        $updateData['refund_inbound_orders'] = 'IB003';
        $updateData['confirm'] = true;

        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $transaction->id, $updateData);
        $response->assertStatus(200);

        $transaction->refresh();
        $this->assertEquals('Updated remark', $transaction->remark);
        $this->assertEquals(100.50, $transaction->amount);
        $this->assertEquals(FinancialTransaction::STATE_PENDING_REVIEW, $transaction->state);
    }
    /**
     * 测试创建虚拟充值草稿
     * @return void
     */
    public function testStoreVirtualRechargeDraft()
    {
        $bodyList = [
            [
                'user_id' => 80000,
                'currency' => 'USD',
                'amount' => 100.00,
                'remark' => 'Virtual recharge test',
                'charged_at' => now()->addDays(1)->toDateTimeString(),
            ]
        ];

        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('POST', 'admin/financial-transactions/virtual-recharges', $body);
            $response->assertStatus(200);
        }

        $transaction = FinancialTransaction::where('type', FinancialTransaction::TYPE_VIRTUAL_RECHARGE)->first();
        $this->assertNotNull($transaction);
        $this->assertEquals(FinancialTransaction::TYPE_VIRTUAL_RECHARGE, $transaction->type);
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction->state);
        $this->assertEquals(100.00, $transaction->amount);
    }

    /**
     * 测试创建虚拟充值确认保存
     * @return void
     */
    public function testStoreVirtualRechargeConfirm()
    {
        $bodyList = [
            [
                'user_id' => 80000,
                'currency' => 'USD',
                'amount' => 100.00,
                'remark' => 'Virtual recharge test',
                'charged_at' => now()->addDays(1)->toDateTimeString(),
                'confirm' => true
            ]
        ];

        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('POST', 'admin/financial-transactions/virtual-recharges', $body);
            $response->assertStatus(200);
        }

        $transaction = FinancialTransaction::where('type', FinancialTransaction::TYPE_VIRTUAL_RECHARGE)->first();
        $this->assertNotNull($transaction);
        $this->assertEquals(FinancialTransaction::TYPE_VIRTUAL_RECHARGE, $transaction->type);
        $this->assertEquals(FinancialTransaction::STATE_PENDING_REVIEW, $transaction->state);
        $this->assertEquals(100.00, $transaction->amount);
    }

    /**
     * 测试创建特殊返款（包含新增字段）
     * @return void
     */
    public function testStoreRefundDraft()
    {
        $bodyList = array(
            0 =>
                array(
                    'user_id' => 80000,
                    'refund_type' => 'special_refund',
                    'currency' => 'USD',
                    'amount' => 0.01,
                    'remark' => 'a',
                    'refund_dimension' => 'warehouse',
                    'refund_warehouse_id' => 1,
                    'refund_inbound_orders' => 'IB001,IB002',
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('POST', 'admin/financial-transactions/refunds', $body);
            $response->assertStatus(200);
        }

        $transaction = FinancialTransaction::where('type', FinancialTransaction::TYPE_REFUND)->first();
        $this->assertNotNull($transaction);
        $this->assertEquals(FinancialTransaction::TYPE_REFUND, $transaction->type);
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction->state);
        $this->assertEquals('special_refund', $transaction->refund_type);
        $this->assertEquals('warehouse', $transaction->refund_dimension);
        $this->assertEquals(1, $transaction->refund_warehouse_id);
        $this->assertEquals('IB001,IB002', $transaction->refund_inbound_orders);
    }

        /**
     * 测试创建特殊返款
     * @return void
     */
    public function testStoreRefundConfirm()
    {
        $bodyList = array(
            0 =>
                array(
                    'user_id' => 80000,
                    'refund_type' => 'special_refund',
                    'currency' => 'USD',
                    'amount' => 0.01,
                    'remark' => 'a',
                    'confirm' => true,
                    'refund_dimension' => 'warehouse',
                    'refund_warehouse_id' => 1,
                    'refund_inbound_orders' => 'IB001,IB002',
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('POST', 'admin/financial-transactions/refunds', $body);
            $response->assertStatus(200);
        }

        $transaction = FinancialTransaction::where('type', FinancialTransaction::TYPE_REFUND)->first();
        $this->assertNotNull($transaction);
        $this->assertEquals(FinancialTransaction::TYPE_REFUND, $transaction->type);
        $this->assertEquals(FinancialTransaction::STATE_PENDING_REVIEW, $transaction->state);
        $this->assertEquals('special_refund', $transaction->refund_type);
    }

    /**
     * 测试创建流水返款
     * @return void
     */
    public function testStoreRefundTypeStatement()
    {

        $statementId = 'W8000025080100001';
        $bodyList = array(
            0 =>
                array(
                    'user_id' => 80000,
                    'refund_type' => 'statement_refund',
                    'currency' => 'USD',
                    'amount' => 0.1,
                    'remark' => 'a',
                    'statements' => [[
                        'statement_id' => $statementId,
                        'currency' => 'USD',
                        'user_id' => 80000,
                        'out' => 0.1,
                        'refund' => 0.1,
                        'remark' => 'a'
                    ]],
                    'warehouse_id' => 2,
                    'state' => 'reserved',
                    'refund_dimension' => 'warehouse',
                    'refund_warehouse_id' => 1,
                    'refund_inbound_orders' => 'IB001,IB002',
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('POST', 'admin/financial-transactions/refunds', $body);
            $response->assertStatus(200);
        }

        $transaction = FinancialTransaction::where('refund_type', 'statement_refund')->first();
        $this->assertNotNull($transaction);
        $this->assertEquals('statement_refund', $transaction->refund_type);
        $this->assertNotNull($transaction->statements);
    }

    /**
     * 测试创建额外扣费
     * @return void
     */
    public function testStoreSurchargeDraft()
    {
        $bodyList = [
            [
                'user_id' => 80000,
                'currency' => 'USD',
                'amount' => 50.00,
                'remark' => 'Surcharge test',
                'charge_items' => [
                    [
                        'key' => 'CHARGE_NAME_SHIPPING',
                        'name' => 'Shipping fee',
                        'amount' => 30.00,
                    ],
                    [
                        'key' => 'HANDLE',
                        'name' => 'Handling fee',
                        'amount' => 20.00,
                    ]
                ]
            ]
        ];

        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('POST', 'admin/financial-transactions/surcharges', $body);
            $response->assertStatus(200);
        }

        $transaction = FinancialTransaction::where('type', FinancialTransaction::TYPE_SURCHARGE)->first();
        $this->assertNotNull($transaction);
        $this->assertEquals(FinancialTransaction::TYPE_SURCHARGE, $transaction->type);
        $this->assertNotNull($transaction->charge_items);
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction->state);
        $this->assertCount(2, $transaction->charge_items);
    }

    /**
     * 测试创建额外扣费（确认后应该是待审核状态而非完成状态）
     * @return void
     */
    public function testStoreSurchargeConfirm()
    {
        $bodyList = [
            [
                'user_id' => 80000,
                'currency' => 'USD',
                'amount' => 50.00,
                'remark' => 'Surcharge test',
                'charge_items' => [
                    [
                        'key' => 'CHARGE_NAME_SHIPPING',
                        'name' => 'Shipping fee',
                        'amount' => 30.00,
                    ],
                    [
                        'key' => 'HANDLE',
                        'name' => 'Handling fee',
                        'amount' => 20.00,
                    ]
                ],
                'confirm' => true
            ]
        ];

        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('POST', 'admin/financial-transactions/surcharges', $body);
            $response->assertStatus(200);
        }

        $transaction = FinancialTransaction::where('type', FinancialTransaction::TYPE_SURCHARGE)
            ->orderBy('id', 'desc')
            ->first();
        $this->assertNotNull($transaction);
        $this->assertEquals(FinancialTransaction::TYPE_SURCHARGE, $transaction->type);
        $this->assertNotNull($transaction->charge_items);
        // 修改：确认后应该提交审核，所以是待审核状态
        $this->assertEquals(FinancialTransaction::STATE_PENDING_REVIEW, $transaction->state);
        $this->assertCount(2, $transaction->charge_items);
    }

    /**
     * 测试提交审核
     * @return void
     */
    public function testSubmit()
    {
        $transaction = factory(FinancialTransaction::class)->state('draft')->state('refund')->create();

        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $transaction->id . '/submit');
        $response->assertStatus(200);

        $transaction->refresh();
        $this->assertEquals(FinancialTransaction::STATE_PENDING_REVIEW, $transaction->state);
    }

    /**
     * 测试审核通过
     * @return void
     */
    public function testApprove()
    {
        // 获取当前登录的管理员ID
        $admin = $this->adminSignIn();
        $adminUser = auth('admin')->user();

        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->type = FinancialTransaction::TYPE_VIRTUAL_RECHARGE;
        $transaction->refund_type = null;
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $transaction->reviewer_users = [1];
        $transaction->charged_at = Carbon::now()->addDays(1);
        $transaction->save();

        $response = $admin->json('PATCH', 'admin/financial-transactions/' . $transaction->id . '/approve');
        
        if($response->status() !== 200){
            dd($transaction->toArray());

        }
        $response->assertStatus(200);

        $transaction->refresh();
        $this->assertEquals(FinancialTransaction::STATE_FINISHED, $transaction->state);
        $this->assertNotNull($transaction->reviewed_at);
        $this->assertNotNull($transaction->review_admin_id);

        // 测试扣费时间晚于审核当天
        $transaction->type = FinancialTransaction::TYPE_VIRTUAL_RECHARGE;
        $transaction->charged_at = Carbon::now()->subDays(1);
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $transaction->save();

        $response = $admin->json('PATCH', 'admin/financial-transactions/' . $transaction->id . '/approve');
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '扣费时间必须晚于审核的当天',
        ]);

    }

    /**
     * 测试驳回审核
     * @return void
     */
    public function testReject()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $transaction->reviewer_users = [1];
        $transaction->save();

        $rejectData = [
            'review_reason' => 'test reject reason'
        ];

        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $transaction->id . '/reject', $rejectData);
        $response->assertStatus(200);

        $transaction->refresh();
        $this->assertEquals(FinancialTransaction::STATE_REJECTED, $transaction->state);
        $this->assertEquals('test reject reason', $transaction->review_reason);
        $this->assertNotNull($transaction->reviewed_at);
        $this->assertNotNull($transaction->review_admin_id);
    }

    /**
     * 测试撤回草稿（包含权限检查）
     * @return void
     */
    public function testRevert()
    {
        $admin = $this->adminSignIn();
        $adminUser = auth('admin')->user();

        // 创建由当前管理员创建的交易
        $transaction = factory(FinancialTransaction::class)->create([
            'admin_id' => $adminUser->id
        ]);
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $transaction->save();

        $response = $admin->json('PATCH', 'admin/financial-transactions/' . $transaction->id . '/revert');
        $response->assertStatus(200);

        $transaction->refresh();
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction->state);

        // 测试非创建者尝试撤回
        $otherTransaction = factory(FinancialTransaction::class)->create([
            'admin_id' => 999 // 不同的管理员ID
        ]);
        $otherTransaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $otherTransaction->save();

        $response = $admin->json('PATCH', 'admin/financial-transactions/' . $otherTransaction->id . '/revert');
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '只允许创建者撤回自己的操作记录为草稿',
        ]);
    }

    /**
     * 测试获取审核者规则
     * @return void
     */
    public function testReviewer()
    {
        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions/reviewer');
        $response->assertStatus(200);
    }

    /**
     * 测试删除财务交易
     * @return void
     */
    public function testDestroy()
    {
        $transaction = factory(FinancialTransaction::class)->make(
            ['state' => FinancialTransaction::STATE_DRAFT]
        );
        $transaction->save();

        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/reservations/486362772096028672
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/financial-transactions/' . $transaction->id, $body);
            $response->assertStatus(200);
        }

        $response = $this->adminSignIn()->json('DELETE', 'admin/financial-transactions/' . $transaction->id + 1);
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '未找到记录',
        ]);
    }

    /**
     * 测试权限检查 - 无审核权限的用户尝试审核
     * @return void
     */
    public function testApproveWithoutPermission()
    {
        $transaction = factory(FinancialTransaction::class)->create([
            'reviewer_users' => [999] // 设置一个不存在的审核用户ID
        ]);
        // 使用普通管理员
        $adminUser = AdminUser::query()->find(2);
        $warehouseId = $adminUser->default_warehouse;
        // 给管理员分配角色
        Enforcer::addRoleForUser((string)$adminUser->id, 'r_' . $adminUser->role_id);
        // 给管理员分配财务审核权限
        Enforcer::addPermissionForUser(
            'r_' . $adminUser->role_id,
            (string)$warehouseId,
            'admin.financial-transactions.approve',
            'r.admin_rule.password_verify == 1',
            'allow'
        );
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $transaction->save();
        $response = $this->adminSignIn($adminUser)->json('PATCH', 'admin/financial-transactions/' . $transaction->id . '/approve');
        $response->assertStatus(422);
        // 只有特定管理员允许审核
        $response->assertJson([
            'message' => '没有审核权限',
        ]);

        $transaction->refresh();
        $this->assertEquals(FinancialTransaction::STATE_PENDING_REVIEW, $transaction->state); // 状态应该保持不变
    }

    /**
     * 测试不同类型交易的业务逻辑
     * @return void
     */
    public function testDifferentTransactionTypes()
    {
        // 测试虚拟充值类型只能提交审核，不能确认
        $virtualRecharge = factory(FinancialTransaction::class)->state('draft')->state('virtual_recharge')->create();
        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $virtualRecharge->id . '/confirm');
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '当前状态不支持该操作',
        ]);

        $virtualRecharge->refresh();
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $virtualRecharge->state);

        // 测试额外扣费类型可以直接确认
        $surcharge = factory(FinancialTransaction::class)->state('draft')->state('surcharge')->create();

        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $surcharge->id . '/confirm');
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '当前状态不支持该操作',
        ]);

        $surcharge->refresh();
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $surcharge->state);
    }

    /**
     * 测试软删除功能
     * @return void
     */
    public function testSoftDelete()
    {
        $transaction = factory(FinancialTransaction::class)->state('draft')->create();

        // 删除交易
        $response = $this->adminSignIn()->json('DELETE', 'admin/financial-transactions/' . $transaction->id);
        $response->assertStatus(200);

        // 验证软删除
        $transaction->refresh();
        $this->assertNotNull($transaction->deleted_at);
        $this->assertEquals(FinancialTransaction::SHOW_STATE_DELETED, $transaction->show_state);
    }

    /**
     * 测试交易ID生成
     * @return void
     */
    public function testTransactionIdGeneration()
    {
        $userId = 80000;
        $transactionId = FinancialTransaction::calcTransactionId($userId);

        $this->assertStringStartsWith('F', $transactionId);
        $this->assertStringContainsString((string)$userId, $transactionId);
        $this->assertStringContainsString(date('ymd'), $transactionId);
    }

    /**
     * 测试获取交易类型列表
     * @return void
     */
    public function testGetTypes()
    {
        $types = FinancialTransaction::getTypes();

        $this->assertContains(FinancialTransaction::TYPE_REFUND, $types);
        $this->assertContains(FinancialTransaction::TYPE_SURCHARGE, $types);
        $this->assertContains(FinancialTransaction::TYPE_VIRTUAL_RECHARGE, $types);
    }

    /**
     * 测试获取返款类型列表
     * @return void
     */
    public function testGetRefundTypes()
    {
        $refundTypes = FinancialTransaction::getRefundTypes();

        $this->assertContains(FinancialTransaction::REFUND_TYPE_STATEMENT, $refundTypes);
        $this->assertContains(FinancialTransaction::REFUND_TYPE_SPECIAL, $refundTypes);
    }

    /**
     * 测试交易动作权限
     * @return void
     */
    public function testTransactionActions()
    {
        // 测试草稿状态的动作
        $draftTransaction = factory(FinancialTransaction::class)->create();
        $actions = $draftTransaction->actions;

        $this->assertContains('view', $actions);
        $this->assertContains('edit', $actions);
        $this->assertContains('delete', $actions);

        // 测试等待审核状态的动作
        $pendingTransaction = factory(FinancialTransaction::class)->create();
        $pendingTransaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $pendingActions = $pendingTransaction->actions;
        $this->assertContains('view', $pendingActions);
    }

    /**
     * 测试复制财务交易 - 成功情况
     * @return void
     */
    public function testDuplicateSuccess()
    {
        // 创建一个被驳回的交易
        $rejectedTransaction = factory(FinancialTransaction::class)->state('refund')->create([
            'user_id' => 80000,
            'currency' => 'USD',
            'amount' => 100.50,
            'remark' => 'Original transaction'
        ]);

        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $rejectedTransaction->id . '/duplicate');
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '当前状态不支持该操作',
        ]);

        $rejectedTransaction->state = FinancialTransaction::STATE_REJECTED;
        $rejectedTransaction->save();

        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $rejectedTransaction->id . '/duplicate');
        $response->assertStatus(200);

        // 验证新交易被创建
        $newTransaction = FinancialTransaction::where('user_id', 80000)
            ->where('state', FinancialTransaction::STATE_DRAFT)
            ->where('amount', 100.50)
            ->where('remark', 'Original transaction')
            ->first();

        $this->assertNotNull($newTransaction);
        $this->assertEquals($rejectedTransaction->type, $newTransaction->type);
        $this->assertEquals($rejectedTransaction->user_id, $newTransaction->user_id);
        $this->assertEquals($rejectedTransaction->currency, $newTransaction->currency);
        $this->assertEquals($rejectedTransaction->amount, $newTransaction->amount);
        $this->assertEquals($rejectedTransaction->remark, $newTransaction->remark);
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $newTransaction->state);
        $this->assertNotEquals($rejectedTransaction->id, $newTransaction->id);
        $this->assertNotEquals($rejectedTransaction->transactionId, $newTransaction->transactionId);

        //测试复制财务交易 - 交易不存在
        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/999999/duplicate');
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '未找到记录',
        ]);
    }

    /**
     * 测试批量返款
     * @return void
     */
    public function testBatchStoreRefunds()
    {
        $header = [
            '客户ID',
            '币种',
            '返款维度',
            '仓库',
            '头程号',
            '返款金额',
            '返款备注',
        ];
        $data = [
            $header,
            [
                80000,
                'USD',
                'warehouse',
                '1',
                '',
                1,
                '运费'
            ]
        ];
        $excel = $this->makeExcel($header, $data);

        $this->adminSignIn()->postJson(
            route('admin.financial-transactions.refunds.batch'),
            ['file' => new UploadedFile($excel, 'test.xlsx'),'type' => 'abc']
        )->assertStatus(422); // 未知的返款类型

        $this->adminSignIn()->postJson(
            route('admin.financial-transactions.refunds.batch'),
            ['file' => new UploadedFile($excel, 'test.xlsx'),'type' => 'special_refund']
        )->assertStatus(200); // 成功

        $header = [
            '客户ID',
            '币种',
            '返款维度',
            '仓库',
            '头程号',
            '返款流水',
            '返款金额',
            '返款备注'
        ];
        $data = [
            $header,
            [
                80000,
                'USD',
                'warehouse',
                '1',
                '',
                'W8000025082100067',
                1,
                '备注'
            ]
        ];
        $excel = $this->makeExcel($header, $data);

        $this->adminSignIn()->postJson(
            route('admin.financial-transactions.refunds.batch'),
            ['file' => new UploadedFile($excel, 'test.xlsx'),'type' => 'statement_refund']
        )->assertStatus(200); // 成功
    }

    /**
     * 测试批量扣费
     * @return void
     */
    public function testBatchStoreSurcharges()
    {

        $header = [
            '客户ID',
            '币种',
            '扣费金额',
            '一级分类',
            '扣费名目',
            '备注'
        ];
        $data = [
            $header,
            [
                80000,
                'USD',
                1,
                '出库单',
                '运费'
            ]
        ];
        $excel = $this->makeExcel($header, $data);

        // 绑定仓库对应渠道
        $this->adminSignIn()->postJson(
            route('admin.financial-transactions.surcharges.batch'),
            ['file' => new UploadedFile($excel, 'test.xlsx')]
        )->assertStatus(200);
    }

    /**
     * 测试复制交易包含新字段
     * @return void
     */
    public function testDuplicateWithNewFields()
    {
        $rejectedTransaction = factory(FinancialTransaction::class)->state('refund')->create([
            'user_id' => 80000,
            'currency' => 'USD',
            'amount' => 100.50,
            'remark' => 'Original transaction',
            'refund_dimension' => 'warehouse',
            'refund_warehouse_id' => 1,
            'refund_inbound_orders' => 'IB001,IB002'
        ]);
        $rejectedTransaction->state = FinancialTransaction::STATE_REJECTED;
        $rejectedTransaction->save();
        $response = $this->adminSignIn()->json('PATCH', 'admin/financial-transactions/' . $rejectedTransaction->id . '/duplicate');
        $response->assertStatus(200);

        // 验证新交易包含所有字段
        $newTransaction = FinancialTransaction::where('user_id', 80000)
            ->where('state', FinancialTransaction::STATE_DRAFT)
            ->where('amount', 100.50)
            ->orderBy('id', 'desc')
            ->first();

        $this->assertNotNull($newTransaction);
        $this->assertEquals('warehouse', $newTransaction->refund_dimension);
        $this->assertEquals(1, $newTransaction->refund_warehouse_id);
        $this->assertEquals('IB001,IB002', $newTransaction->refund_inbound_orders);
    }

    /**
     * 测试导出Excel功能
     * @return void
     */
    public function testExportExcel()
    {
        factory(FinancialTransaction::class, 5)->create([
            'user_id' => 80000
        ]);

        $response = $this->adminSignIn()->json('GET', 'admin/financial-transactions', [
            'exportExcel' => true,
            'queryUserId' => 80000
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'res',
                'taskName',
                'id'
            ]
        ]);
    }


}
//@codingStandardsIgnoreEnd
