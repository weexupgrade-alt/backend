<?php

namespace Tests\Unit\Models;

use App\Models\FinancialTransaction;
use App\User;
use App\AdminUser;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Tests\UnitTestCase;
use Mockery;

class FinancialTransactionTest extends UnitTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('surcharge')->withAnyArgs()->andReturn(['statement_id' => 'W123456']);
            $mock->shouldReceive('virtualRecharge')->withAnyArgs()->andReturn(['statement_id' => 'W123456']);
            $mock->shouldReceive('refund')->withAnyArgs()->andReturn(['statement_id' => 'W123456']);
        });
        // Mock financial config
        Config::set('financial', [
            'reviewers' => [
                'roles' => [1, 2],
                'users' => [1, 2, 3]
            ],
            'review_rule' => [
                'refund' => [
                    [
                        'amount' => ['gt' => 0, 'lte' => 100],
                        'type' => 'role',
                        'role_id' => 1
                    ],
                    [
                        'amount' => ['gt' => 100, 'lte' => 1000],
                        'type' => 'user',
                        'user_id' => 1
                    ]
                ],
                'virtual_recharge' => [
                    [
                        'amount' => ['gt' => 0, 'lte' => 500],
                        'type' => 'role',
                        'role_id' => 2
                    ]
                ]
            ]
        ]);
    }

    public function testBootWithFinancialTransaction()
    {
        $user = factory(User::class)->create();
        $admin = factory(AdminUser::class)->create();

        $transaction = factory(FinancialTransaction::class)->create([
            'user_id' => $user->id,
            'admin_id' => $admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'amount' => 100.50,
            'currency' => 'USD'
        ]);

        $this->assertInstanceOf(FinancialTransaction::class, $transaction);
        $this->assertEquals($user->id, $transaction->user_id);
        $this->assertEquals($admin->id, $transaction->admin_id);
        $this->assertEquals(FinancialTransaction::TYPE_REFUND, $transaction->type);
        $this->assertEquals(100.50, $transaction->amount);
        $this->assertEquals('USD', $transaction->currency);
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction->state);
        $this->assertNotNull($transaction->transactionId);
    }

    public function testBootWhenGeneratesTransactionId()
    {
        $user = factory(User::class)->create();
        $transaction = factory(FinancialTransaction::class)->create([
            'user_id' => $user->id
        ]);

        $this->assertNotNull($transaction->transactionId);
        $this->assertStringStartsWith('F', $transaction->transactionId);
        $this->assertStringContainsString((string)$user->id, $transaction->transactionId);
        $this->assertStringContainsString(date('ymd'), $transaction->transactionId);
    }

    public function testBootWhenUpdatesReviewerOnCreation()
    {
        $user = factory(User::class)->create();

        // Test role-based reviewer for refund <= 100
        $transaction = factory(FinancialTransaction::class)->create([
            'user_id' => $user->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'amount' => 50
        ]);

        $this->assertContains(1, $transaction->reviewer_roles);

        // Test user-based reviewer for refund > 100
        $transaction2 = factory(FinancialTransaction::class)->create([
            'user_id' => $user->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'amount' => 200
        ]);

        $this->assertContains(1, $transaction2->reviewer_users);
    }

    public function testBootWhenCastsJsonFieldsCorrectly()
    {
        $chargeItems = [
            ['key' => 'SHIPPING', 'name' => 'Shipping Fee', 'amount' => 10.5, 'currency' => 'USD']
        ];
        $statements = [
            ['statement_id' => 'S123456', 'refund' => 50.0, 'currency' => 'USD', 'remark' => 'Test']
        ];

        $transaction = factory(FinancialTransaction::class)->create([
            'charge_items' => $chargeItems,
            'statements' => $statements
        ]);

        $this->assertEquals($chargeItems, $transaction->charge_items);
        $this->assertEquals($statements, $transaction->statements);
    }

    public function testBootWhenHasCorrectDefaultState()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction->state);
    }

    public function testBootWhenCanTransitionFromDraftToPendingReview()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft')->create([
            'type' => FinancialTransaction::TYPE_REFUND
        ]);

        $this->assertTrue($transaction->canRunEvent('submit'));
        $transaction->runEvent('submit');

        $this->assertEquals(FinancialTransaction::STATE_PENDING_REVIEW, $transaction->state);
    }

    public function testBootWhenCanConfirmSurchargeDirectly()
    {

        $transaction = factory(FinancialTransaction::class)->states('draft', 'surcharge')->create();

        $this->assertTrue($transaction->canRunEvent('confirm'));
        $transaction->runEvent('confirm');

        $this->assertEquals(FinancialTransaction::STATE_FINISHED, $transaction->state);
        $this->assertNotNull($transaction->statementId);
    }

    public function testBootWhenCanApprovePendingReviewTransaction()
    {
        $transaction = factory(FinancialTransaction::class)->create([
            'state' => FinancialTransaction::STATE_PENDING_REVIEW,
            'type' => FinancialTransaction::TYPE_REFUND
        ]);
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $this->assertTrue($transaction->canRunEvent('approve'));
        $transaction->runEvent('approve');

        $this->assertEquals(FinancialTransaction::STATE_FINISHED, $transaction->state);
        $this->assertNotNull($transaction->statementId);
    }

    public function testBootWhenCanRejectPendingReviewTransaction()
    {
        $transaction = factory(FinancialTransaction::class)->create([
            'state' => FinancialTransaction::STATE_PENDING_REVIEW
        ]);
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $this->assertTrue($transaction->canRunEvent('reject'));
        $transaction->runEvent('reject');

        $this->assertEquals(FinancialTransaction::STATE_REJECTED, $transaction->state);
    }

    public function testBootWhenCanRevertPendingReviewTransaction()
    {
        $transaction = factory(FinancialTransaction::class)->create([
            'state' => FinancialTransaction::STATE_PENDING_REVIEW
        ]);
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $this->assertTrue($transaction->canRunEvent('revert'));
        $transaction->runEvent('revert');

        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction->state);
    }

    public function testBootWhenReturnsCorrectActionsForDraftState()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft', 'surcharge')->create();
        $actions = $transaction->actions;

        $this->assertContains('view', $actions);
        $this->assertContains('edit', $actions);
        $this->assertContains('delete', $actions);
        $this->assertContains('submit', $actions);
    }

    public function testBootWhenReturnsCorrectActionsForDraftRefund()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft', 'refund')->create();
        $actions = $transaction->actions;

        $this->assertContains('view', $actions);
        $this->assertContains('edit', $actions);
        $this->assertContains('delete', $actions);
        $this->assertContains('submit', $actions);
        $this->assertNotContains('confirm', $actions);
    }

    public function testBootWhenReturnsCorrectActionsForPendingReviewState()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $actions = $transaction->actions;

        $this->assertContains('view', $actions);
        $this->assertNotContains('edit', $actions);
        $this->assertNotContains('delete', $actions);
    }

    public function testBootWhenReturnsCorrectActionsForRejectedState()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->state = FinancialTransaction::STATE_REJECTED;
        $actions = $transaction->actions;

        $this->assertContains('view', $actions);
        $this->assertContains('duplicate', $actions);
    }

    public function testBootWhenShowsDeletedStateWhenSoftDeleted()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->delete();

        $this->assertEquals(FinancialTransaction::SHOW_STATE_DELETED, $transaction->show_state);
    }

    public function testBootWhenShowsNormalStateWhenNotDeleted()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $this->assertEquals(FinancialTransaction::STATE_DRAFT, $transaction->show_state);
    }

    public function testBootWhenCanUpdateWhenInDraftState()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft')->create();
        $this->assertTrue($transaction->canUpdate());
    }

    public function testBootWhenCannotUpdateWhenNotInDraftState()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $this->assertFalse($transaction->canUpdate());
    }

    public function testBootWhenCanDuplicateWhenRejected()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->state = FinancialTransaction::STATE_REJECTED;
        $this->assertTrue($transaction->canDuplicate());
    }

    public function testBootWhenCannotDuplicateWhenNotRejected()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft')->create();
        $this->assertFalse($transaction->canDuplicate());
    }

    public function testBootWhenCannotConfirmNonSurchargeTransaction()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft', 'refund')->create();
        $this->assertFalse($transaction->canConfirm());
    }

    public function testBootWhenCanSubmitRefundInDraftState()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft', 'refund')->create();
        $this->assertTrue($transaction->canSubmit());
    }

    public function testBootWhenCanSubmitVirtualRechargeInDraftState()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft', 'virtual_recharge')->create();
        $this->assertTrue($transaction->canSubmit());
    }


    public function testBootWhenCanDeleteWhenInDraftStateAndNotTrashed()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft')->create();
        $this->assertTrue($transaction->canDelete());
    }

    public function testBootWhenCannotDeleteWhenNotInDraftState()
    {
        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->state = FinancialTransaction::STATE_PENDING_REVIEW;
        $this->assertFalse($transaction->canDelete());
    }

    public function testBootWhenCannotDeleteWhenTrashed()
    {
        $transaction = factory(FinancialTransaction::class)->states('draft')->create();
        $transaction->delete();
        $this->assertFalse($transaction->canDelete());
    }

    public function testBootWhenCanReviewWhenUserHasRolePermission()
    {
        $admin = factory(AdminUser::class)->create(['role_id' => 1]);
        Auth::guard('admin')->login($admin);
        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->reviewer_roles = [1, 2];

        $this->assertTrue($transaction->canReview());
    }

    public function testBootWhenCanReviewWhenUserHasUserPermission()
    {
        $admin = factory(AdminUser::class)->create();
        Auth::guard('admin')->login($admin);

        $transaction = factory(FinancialTransaction::class)->create();
        $transaction->reviewer_users = [$admin->id, 2,3];


        $this->assertTrue($transaction->canReview());
    }

    public function testBootWhenCannotReviewWhenUserHasNoPermission()
    {
        $admin = factory(AdminUser::class)->create(['role_id' => 3]);
        Auth::guard('admin')->login($admin);

        $transaction = factory(FinancialTransaction::class)->create([
            'reviewer_roles' => [1, 2],
            'reviewer_users' => [1, 2, 3]
        ]);

        $this->assertFalse($transaction->canReview());
    }

    public function testBootWhenCannotReviewWhenNoAdminLoggedIn()
    {
        $transaction = factory(FinancialTransaction::class)->create([
            'reviewer_roles' => [1, 2]
        ]);

        $this->assertFalse($transaction->canReview());
    }

    public function testBootWhenHasReviewerRelationship()
    {
        $reviewer = factory(AdminUser::class)->create();
        $transaction = factory(FinancialTransaction::class)->create([
            'review_admin_id' => $reviewer->id
        ]);

        $this->assertInstanceOf(AdminUser::class, $transaction->reviewer);
        $this->assertEquals($reviewer->id, $transaction->reviewer->id);
    }

    public function testBootWhenCalculatesTransactionIdCorrectly()
    {
        $userId = 123;
        $today = date('ymd');

        $transactionId = FinancialTransaction::calcTransactionId($userId);

        $this->assertStringStartsWith('F', $transactionId);
        $this->assertStringContainsString((string)$userId, $transactionId);
        $this->assertStringContainsString($today, $transactionId);
        $this->assertEquals(1 + strlen((string)$userId) + 6 + 5, strlen($transactionId)); // F + userId + ymd + 4位序号
    }

    public function testBootWhenReturnsCorrectTransactionIdPrefix()
    {
        $this->assertEquals('F', FinancialTransaction::getTransactionIdPrefix());
    }

    public function testBootWhenReturnsCorrectTypes()
    {
        $types = FinancialTransaction::getTypes();
        $expectedTypes = [
            FinancialTransaction::TYPE_REFUND,
            FinancialTransaction::TYPE_SURCHARGE,
            FinancialTransaction::TYPE_VIRTUAL_RECHARGE
        ];

        $this->assertEquals($expectedTypes, $types);
    }

    public function testBootWhenReturnsCorrectRefundTypes()
    {
        $refundTypes = FinancialTransaction::getRefundTypes();
        $expectedTypes = [
            FinancialTransaction::REFUND_TYPE_STATEMENT,
            FinancialTransaction::REFUND_TYPE_SPECIAL
        ];

        $this->assertEquals($expectedTypes, $refundTypes);
    }

    public function testBootWhenConvertsImagesToOssUrls()
    {
        $images = ['image1.jpg', 'image2.png'];
        $transaction = factory(FinancialTransaction::class)->make([
            'images' => $images
        ]);

        $result = $transaction->images;

        $this->assertIsArray($result);
    }

    public function testBootWhenHandlesNullImages()
    {
        $transaction = factory(FinancialTransaction::class)->make([
            'images' => null
        ]);

        $this->assertEquals([], $transaction->images);
    }

    public function testBootWhenConvertsAttachmentsToOssUrls()
    {
        $attachments = ['file1.pdf', 'file2.doc'];
        $transaction = factory(FinancialTransaction::class)->make([
            'attachments' => $attachments
        ]);

        $result = $transaction->attachments;

        $this->assertIsArray($result);
    }

    public function testBootWhenHandlesNullAttachments()
    {
        $transaction = factory(FinancialTransaction::class)->make([
            'attachments' => null
        ]);

        $this->assertEquals([], $transaction->attachments);
    }

    public function testBootWhenExecutesDoSurchargeCorrectly()
    {
        $chargeItems = [
            ['key' => 'SHIPPING', 'amount' => 10.5],
            ['key' => 'HANDLE', 'amount' => 5.0]
        ];

        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_SURCHARGE,
            'charge_items' => $chargeItems,
            'amount' => 15.5,
            'currency' => 'USD',
            'remark' => 'Test surcharge'
        ]);

        // Mock user_panel service
        $mockUserPanel = Mockery::mock();
        $mockUserPanel->shouldReceive('surcharge')
            ->once()
            ->with(
                $transaction->id,
                $transaction->user_id,
                Mockery::type('array'),
                15.5,
                'USD',
                'Test surcharge',
                ['eng_message' => 'Surcharge :Test surcharge']
            )
            ->andReturn(['statement_id' => 'S123456']);
        app()->instance('user_panel', $mockUserPanel);

        $transaction->doSurcharge();

        $this->assertEquals('S123456', $transaction->statementId);
    }

    public function testBootWhenExecutesDoRefundCorrectly()
    {
        $statements = [
            ['statement_id' => 'S123', 'refund' => 50.0, 'currency' => 'USD', 'remark' => 'Test']
        ];

        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'statements' => $statements,
            'amount' => 50.0,
            'currency' => 'USD',
            'remark' => 'Test refund'
        ]);

        // Mock user_panel service
        $mockUserPanel = Mockery::mock();
        $mockUserPanel->shouldReceive('refund')
            ->once()
            ->with(
                $transaction->id,
                $transaction->user_id,
                FinancialTransaction::REFUND_TYPE_STATEMENT,
                $statements,
                50.0,
                'USD',
                'Test refund',
                ['eng_message' => 'Refund :Test refund']
            )
            ->andReturn(['statement_id' => 'R123456']);
        app()->instance('user_panel', $mockUserPanel);

        $transaction->doRefund();

        $this->assertEquals('R123456', $transaction->statementId);
    }

    public function testBootWhenExecutesDoVirtualRechargeCorrectly()
    {
        $chargedAt = Carbon::now()->format('Y-m-d H:i:s');
        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_VIRTUAL_RECHARGE,
            'charged_at' => $chargedAt,
            'amount' => 100.0,
            'currency' => 'USD',
            'remark' => 'Test virtual recharge'
        ]);

        // Mock user_panel service
        $mockUserPanel = Mockery::mock();
        $mockUserPanel->shouldReceive('virtualRecharge')
            ->once()
            ->with(
                $transaction->id,
                $transaction->user_id,
                $chargedAt,
                100.0,
                'USD',
                'Test virtual recharge',
                ['eng_message' => 'Virtual Recharge :Test virtual recharge']
            )
            ->andReturn(['statement_id' => 'V123456']);
        app()->instance('user_panel', $mockUserPanel);

        $transaction->doVirtualRecharge();

        $this->assertEquals('V123456', $transaction->statementId);
    }

    public function testBootWhenValidateStatementsSkipsNonStatementRefund()
    {
        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_SPECIAL,
            'amount' => 100.0,
            'currency' => 'USD'
        ]);

        // 特殊返款类型不应该抛出异常
        $transaction->validateStatements();
        $this->assertTrue(true);
    }

    public function testBootWhenValidateStatementsThrowsExceptionWhenRefundNotEqualAmount()
    {
        $this->expectException(\App\Exceptions\LogicException::class);
        $this->expectExceptionMessage(trans('financial-transactions.statement.refund-neq-amount'));

        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 100.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 50.0, 'out' => 100.0],
                ['statement_id' => 'S123457', 'refund' => 30.0, 'out' => 50.0]
            ]
        ]);

        $transaction->validateStatements();
    }

    public function testBootWhenValidateStatementsThrowsExceptionWhenRefundExceedOut()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        // 创建一个已审核的历史交易
        $existingTransaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 80.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 80.0, 'out' => 100.0]
            ]
        ]);
        // 使用 DB 查询直接更新状态为已完成，绕过模型事件
        \DB::table('financial_transactions')->where('id', $existingTransaction->id)->update(['state' => FinancialTransaction::STATE_FINISHED]);

        // 创建新交易（草稿状态），会导致累计返款超过 out
        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 30.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 30.0, 'out' => 100.0]
            ]
        ]);

        // review=false 时会加上当前单据的金额，导致超过 out
        $transaction->validateStatements(false);
    }

    public function testBootWhenValidateStatementsWithReviewParameterTrue()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        // 创建一个已审核的历史交易，恰好达到上限
        $existingTransaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 100.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 100.0, 'out' => 100.0]
            ]
        ]);
        // 使用 DB 查询直接更新状态为已完成，绕过模型事件
        \DB::table('financial_transactions')->where('id', $existingTransaction->id)->update(['state' => FinancialTransaction::STATE_FINISHED]);

        // 创建待审核交易（准备审核但还未审核）
        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 10.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 10.0, 'out' => 100.0]
            ]
        ]);
        // 使用 DB 查询直接更新状态为待审核，绕过模型事件
        \DB::table('financial_transactions')->where('id', $transaction->id)->update(['state' => FinancialTransaction::STATE_PENDING_REVIEW]);

        // review=true 表示已审核，不加上当前单据的金额，但历史已达上限，所以应该抛出异常
        $transaction->validateStatements(true);
    }

    public function testBootWhenValidateStatementsPassesWithValidData()
    {
        // 创建一个已审核的历史交易
        $existingTransaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 50.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 50.0, 'out' => 100.0]
            ]
        ]);
        // 使用 DB 查询直接更新状态为已完成，绕过模型事件
        \DB::table('financial_transactions')->where('id', $existingTransaction->id)->update(['state' => FinancialTransaction::STATE_FINISHED]);

        // 创建新交易（草稿状态），累计返款不会超过 out
        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 40.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 40.0, 'out' => 100.0]
            ]
        ]);

        // 不应该抛出异常（草稿状态不会被查询包含）
        $transaction->validateStatements();
        $this->assertTrue(true);
    }

    public function testBootWhenValidateStatementsWithMultipleStatements()
    {
        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 150.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 50.0, 'out' => 100.0],
                ['statement_id' => 'S123457', 'refund' => 50.0, 'out' => 100.0],
                ['statement_id' => 'S123458', 'refund' => 50.0, 'out' => 100.0]
            ]
        ]);

        // 不应该抛出异常
        $transaction->validateStatements();
        $this->assertTrue(true);
    }

    public function testBootWhenValidateStatementsWithExactAmountMatch()
    {
        // 创建已审核的历史交易，恰好等于 out
        $existingTransaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 100.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 100.0, 'out' => 100.0]
            ]
        ]);
        // 使用 DB 查询直接更新状态为已完成，绕过模型事件
        \DB::table('financial_transactions')->where('id', $existingTransaction->id)->update(['state' => FinancialTransaction::STATE_FINISHED]);

        $this->expectException(\App\Exceptions\LogicException::class);

        // 再次返款应该失败（草稿状态）
        $transaction = factory(FinancialTransaction::class)->create([
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'amount' => 10.0,
            'currency' => 'USD',
            'statements' => [
                ['statement_id' => 'S123456', 'refund' => 10.0, 'out' => 100.0]
            ]
        ]);

        // review=false 时会加上当前单据的金额，导致超过 out
        $transaction->validateStatements(false);
    }
}
