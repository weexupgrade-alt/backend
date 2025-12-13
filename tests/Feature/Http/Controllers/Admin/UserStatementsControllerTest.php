<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use App\OutboundOrder;
use App\InboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\User;
use App\Warehouse;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class UserStatementsControllerTest extends FeatureTestCase
{
    use WithFaker;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        
    }

    public function testIndex()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.user-statements.index';

        $response = $this->get(route($baseUrl, [
            'exportExcel' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);

        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'queryDateRange' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        foreach (GeneralParameterValidationParamsTest::validateQueryUserIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'queryUserId' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }
    }

    public function testGetUserIdFromOrderId()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.user-statements.get-user-id-from-order-id';

        $order = factory(OutboundOrder::class)->create();
        $response = $this->get(route($baseUrl, [
            'id' => $order->orderId,
        ]));
        $response->assertOk();
    }

    public function testEditBill()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.user-statements.bill-edit';

        $response = $this->get(route($baseUrl, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);
    }

    public function testBill()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.user-statements.bill';

        foreach (GeneralParameterValidationParamsTest::validateQueryUserIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'user_id' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'queryDateRange' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }
    }

    /**
     * @test
     * @group test-add-and-deduce-balance-money
     * @return void
     */
    public function testStoreWhenAddAndDeduceBalanceMoney()
    {
        $user = User::query()->first();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $user->id,
        ]);
        $params = [
            'order_id' => 'asdasd',
            'user_id' => 81001,
            'amount' => 100,
        ];
        // 断言是否传递币种参数
        $response = $this->adminSignIn()->postJson('/admin/user-statements', $params);
        $response->assertStatus(422);

        $params['currency'] = 'ZXC';
        $response = $this->adminSignIn()->postJson('/admin/user-statements', $params);
        $response->assertStatus(422);

        // 断言订单号错误
        $params['currency'] = Warehouse::CURRENCY_USD;
        $response = $this->adminSignIn()->postJson('/admin/user-statements', $params);
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('无效的订单号 请核对', $content['message']);

        // 断言订单号和用户不匹配
        $params['order_id'] = $outboundOrder->orderId;
        $response = $this->adminSignIn()->postJson('/admin/user-statements', $params);
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('订单号与客户ID不匹配 请核对', $content['message']);

        $params['user_id'] = $user->id;
        // 断言用户美元扣减金额
        $params['amount'] = -100;
        $response = $this->adminSignIn()->postJson('/admin/user-statements', $params);
        $response->assertStatus(200);

        // 断言用户加币扣减金额
        $outboundOrder->currency = Warehouse::CURRENCY_CAD;
        $outboundOrder->save();
        $params['currency'] = Warehouse::CURRENCY_CAD;
        $response = $this->adminSignIn()->postJson('/admin/user-statements', $params);
        $response->assertStatus(200);

        // 断言用户新增余额
        $params['amount'] = 100;
        $response = $this->adminSignIn()->postJson('/admin/user-statements', $params);
        $response->assertStatus(200);
    }
    /**
     * 测试选择币种错误
     */
    public function testStoreWithWrongCurrency()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'currency' => Warehouse::CURRENCY_USD
        ]);
        $this->assertEquals('USD', $order->currency);
        $this->adminSignIn()->postJson(route('admin.user-statements.store'), [
            'remark' => '订单补扣',
            'user_id' => $order->user_id,
            'order_id' => $order->orderId,
            'amount' => 100,
            'currency' => Warehouse::CURRENCY_CAD
        ])->assertStatus(422) //订单号币种与选择的币种不匹配 请核对
        ->assertSee('\u8ba2\u5355\u53f7\u5e01\u79cd\u4e0e\u9009\u62e9\u7684\u5e01\u79cd\u4e0d\u5339\u914d \u8bf7\u6838\u5bf9');
    }

    /**
     * 从订单号获取用户ID和币种
     */
    public function testGetUserIdFromOrderIdWithManyOrderType()
    {
        $this->adminSignIn()->get(route('admin.user-statements.get-user-id-from-order-id', [
            'id' => 123456
        ]))->assertStatus(422)
        ->assertSee('\u672a\u627e\u5230\u8ba2\u5355\u8bb0\u5f55'); // 订单查找失败
        $orderList = [
            ReturnPlanEntry::class => 'entryId',
            OutboundOrder::class => 'orderId',
            OutboundOrder::class => 'orderId',
            ReturnOrder::class => 'orderId',
            InboundOrder::class => 'entryId',
        ];
        foreach ($orderList as $class => $idKey) {
            $order = factory($class)->create([
                'currency' => $this->faker->randomElement([Warehouse::CURRENCY_CAD, Warehouse::CURRENCY_USD])
            ]);
            $this->adminSignIn()->get(route('admin.user-statements.get-user-id-from-order-id', [
            'id' => $order->$idKey
            ]))->assertStatus(200)
            ->assertJsonFragment(['user_id' => $order->user_id,'currency' => $order->currency]);
        }
    }
}
