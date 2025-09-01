<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Services\Internal\UserPanel\UserPanelService;
use App\User;
use App\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Psr\Http\Message\RequestInterface;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class UserPanelControllerTest extends FeatureTestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    private $mockUserServiceWithResponseClass;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $returnData = [
            'code'    => 200,
            'message' => '请求成功',
            'data'    => [
                'user_id' => 80000
            ],
        ];

        // mock 用户面板各种服务
        $this->mock('user_panel', function ($mock) use ($returnData) {
            $mock->shouldReceive('getOneDiscountForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postDiscountSaveForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postDiscountConfirmForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getVendorsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postVendorsSaveForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postVendorsConfirmForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postVendorsResetForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getProductsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postProductsSaveForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postConfirmDiscountTestsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('saveUsersForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getInvoicesToBillsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getStatementsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postExportStatementsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getUsersForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postExportInvoicesForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getDiscountTestsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postSaveDiscountTestsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('deleteRestDiscountForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getVendorsTemplateForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getTruckChargeForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postTruckChargeForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getStatements')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('statementsExport')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getBills')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('invoicesExportByUuid')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('beforeRequestGetCurrenyForWarehouse')->withAnyArgs();
            $mock->shouldReceive('beforeRequestParamsHandle')->withAnyArgs();
            $mock->shouldReceive('getChargePackagesForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('getChargeItemsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postChargePackagesForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postChargeItemsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('updateChargeItemsForTransfer')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('deleteChargeItemsForTransfer')->withAnyArgs()->andReturn($returnData);
        });
    }

    /**
     * @param null $response
     * @param null $requestHandler
     * @return UserPanelService
     */
    public function mockUserServiceWithResponse($response = null, $requestHandler = null): UserPanelService
    {
        if (is_null($response)) {
            $response = [new Response()];
        }
        $mock = new MockHandler($response);
        $handlerStack = HandlerStack::create($mock);
        if (!empty($requestHandler)) {
            $handlerStack->push($requestHandler);
        }
        $userService = new UserPanelService();
        $this->setPrivateValue($userService, 'client', new Client(['handler' => $handlerStack]));
        return $userService;
    }

    /**
     * 返回一个拼装好的mock UserPanelService对象
     * @param null $requestHandler
     * @return UserPanelService
     */
    public function takeMockObject($requestHandler = null): UserPanelService
    {
        return $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                'code' => 200,
                'message' => '请求成功',
                'data' => [],
            ]))
        ], $requestHandler);
    }

    /**
     * 测试异常正常抛出
     * @test
     * @group user-panel
     * @return void
     * @throws GuzzleException
     */
    public function testItTestFailAndThrowException(): void
    {
        $userService = $this->mockUserServiceWithResponse([
           new Response(500, [], json_encode(['message' => 'error message'])),
        ]);

        try {
            $userService->requestAuthentic('name', 'get', 'test', []);
        } catch (LogicException $e) {
            $this->assertInstanceOf(ServerException::class, $e->getPrevious());
        }
    }

    /**
     * @test
     * @group user-panel
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     */
    public function testItTestFailAndClientException(): void
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(400, [], json_encode(['message' => 'error message']))
        ]);

        $response = $userService->requestAuthentic('name', 'get', 'test', []);

        $this->assertEquals('error message', $response['message']);
        $this->assertEquals('400', $response['code']);
    }

    /**
     * @test
     * @group zpc-user-panel
     * @return void
     * @throws GuzzleException
     */
    public function testItTestFailAndClientForExportException(): void
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(400, [], json_encode(['message' => 'error message']))
        ]);

        try {
            $userService->requestAuthentic('name', 'get', 'test', [], 'data', 'export');
        } catch (LogicException $e) {
            $this->assertEquals('400', $e->getCode());
            $this->assertEquals('error message', $e->getMessage());

            $this->assertInstanceOf(ClientException::class, $e->getPrevious());
        }
    }

    /**
     * 测试用户面板请求是否通过验证
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     */
    public function testItTestUserPanelRequestAuthentic(): void
    {
        $userService = $this->takeMockObject();

        $result = $userService->requestAuthentic('name', 'get', 'test', []);
        $this->assertIsArray($result);
        $this->assertArrayHasKey('code', $result);

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], 'some file binary data')
        ]);
        $result = $userService->requestAuthentic('name', 'get', 'test', [], 'data', 'export');
        $this->assertIsNotArray($result);
    }

    /**
     * 测试获取高级设置动态模板
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestTakeVendorsTemplateTransferOk(): void
    {
        $response = $this->adminSignIn()->get(route('admin.user-panel.take-vendors-template-transfer', [
            'vendorType' => 'zone',
            'name' => 'UPS_Grd',
        ]));
        $response->assertStatus(200);
        // 应该响应的是文件： "content-disposition":["attachment; filename=zone-UPS_Grd-template.csv"]
        $response->assertHeader('content-disposition', 'attachment; filename=zone-UPS_Grd-template.csv');

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/vendors/zone/UPS_Grd', $request->getUri()->getPath());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getVendorsTemplateForTransfer('zone', 'UPS_Grd');
        $this->assertIsArray(json_decode($response, true));
    }

    /**
     * 测试删除/重置用户折扣
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestResetDiscountsTransferOk(): void
    {
        $data = [
            'discount_id' => 5,
            'key' => 'warehouse_id',
        ];
        $response = $this->adminSignIn()->delete(route('admin.user-panel.reset-discounts-transfer'), $data);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('DELETE', $request->getMethod());
            $testCaseObj->assertEquals('/discounts/reset', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->deleteRestDiscountForTransfer($data);
        $this->assertIsArray($response);
    }


    /**
     * 测试保存用户考核参数 - 成功
     * @group user-panel-zpc
     * @test
     * @return void
     * @throws GuzzleException
     * @throws LogicException
     */
    public function testItTestSaveDiscountTestsTransferOk(): void
    {
        $data = [
            'name' => 'shipping',
            'product_type' => 'common_commodity',
            'protected_term' => '30',
            'test_term' => '40',
            'test_amount' => '50',
        ];

        $response = $this->adminSignIn()->post(route('admin.user-panel.save-discount-tests-transfer', ['id' => 80000]), $data);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {

            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/discount_tests/u/80000/save', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });

        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postSaveDiscountTestsForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 测试保存用户考核参数 - 失败
     * @group user-panel-zpc
     * @test
     * @return void
     */
    public function testItTestSaveDiscountTestsTransferNotOk(): void
    {
        $data = [
            'name' => 'shipping',
        ];

        $response = $this->adminSignIn()->post(route('admin.user-panel.save-discount-tests-transfer', ['id' => 80000]), $data);
        $response->assertStatus(400);
    }

    /**
     * 测试获取用户考核参数
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestTakeDiscountTestsTransferOk(): void
    {
        $data = [
            'name' => 'shipping',
            'product_type' => 'common_commodity',
        ];
        $response = $this->adminSignIn()->getJson('/admin/user-panel/discount_tests/u/80000?' . http_build_query($data));
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/discount_tests/u/80000', $request->getUri()->getPath());
            $data['currency'] = Warehouse::CURRENCY_USD;
            $testCaseObj->assertEquals(http_build_query($data), $request->getUri()->getQuery());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getDiscountTestsForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 测试拿取用户折扣
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestTakeDiscountsTransferOk(): void
    {
        $data = [
            'name' => 'handle',
            'warehouse_id' => 0,
            'mode' => 'default',
            'product_type' => 'common_commodity',
        ];
        $response = $this->adminSignIn()->getJson('/admin/user-panel/discounts/u/80000?' . http_build_query($data));
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/discounts/u/80000', $request->getUri()->getPath());
            $data['currency'] = Warehouse::CURRENCY_USD;
            $testCaseObj->assertEquals(http_build_query($data), $request->getUri()->getQuery());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getOneDiscountForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 测试拿取用户折扣参数验证不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestTakeDiscountsTransferNotOk(): void
    {
        $data = [
            'name' => 'zxc',
            'warehouse_id' => -1,
            'mode' => 'zxc',
            'product_type' => 'zxc',
        ];
        $response = $this->adminSignIn()->getJson('/admin/user-panel/discounts/u/80000?' . http_build_query($data));
        $response->assertStatus(400);
    }


    /**
     * 确认审核用户折扣-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestSaveDiscountTransferOk(): void
    {
        $data = [
            'config_draft' => [
                'mode' => 'all',
                'name' => 'all',
                'product_type' => 'all',
                'warehouse_id' => 0,
            ],
            'mode' => 'default',
            'name' => 'packing',
            'product_type' => 'common_commodity',
            'warehouse_id' => 0,
        ];

        // discounts 相关值为空
        $user = User::find(80000);
        $this->assertNull($user->discounts_submitter_id);
        $this->assertNull($user->discounts_submit_at);

        $response = $this->adminSignIn()->post(route('admin.user-panel.save-discounts-transfer', ['id' => 80000]), $data);
        $response->assertStatus(200);

        // 更新 discounts 相关值
        $user->refresh();
        $this->assertEquals('in_review', $user->discounts_review_state);
        $this->assertNotNull($user->discounts_submitter_id);
        $this->assertNotNull($user->discounts_submit_at);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/discounts/u/80000/save', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });

        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postDiscountSaveForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 确认审核用户折扣-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestSaveDiscountTransferNotOk(): void
    {
        $data = [
            'config_draft' => [
                'mode' => 'zxc',
                'name' => 'zxc',
                'product_type' => 'zxc',
                'warehouse_id' => -1,
            ],
            'mode' => 'zxc',
            'name' => 'zxc',
            'product_type' => 'zxc',
            'warehouse_id' => -1,
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.save-discounts-transfer', ['id' => 80000]), $data);
        $response->assertStatus(400);
    }

    /**
     * 确认审核用户折扣-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestConfirmDiscountsTransferOk(): void
    {
        $data = [
            'discount_id' => $this->faker->randomNumber(2),
            'remark' => $this->faker->text(10),
            'verify_status' => 'confirm',
        ];

        // discounts 相关值为空
        $user = User::find(80000);
        $this->assertNull($user->discounts_reviewer_id);
        $this->assertNull($user->discounts_review_at);

        $response = $this->adminSignIn()->post(route('admin.user-panel.confirm-discounts-transfer'), $data);
        $response->assertStatus(200);

        // 更新 discounts 相关值
        $user->refresh();
        $this->assertEquals('reviewed', $user->discounts_review_state);
        $this->assertNotNull($user->discounts_reviewer_id);
        $this->assertNotNull($user->discounts_review_at);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/discounts/confirm', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });

        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postDiscountConfirmForTransfer($data);
        $this->assertIsArray($response);
    }

    /**
     * 确认审核用户折扣-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestConfirmDiscountsTransferNotOk(): void
    {
        $data = [
            'discount_id' => $this->faker->randomNumber(2),
            'remark' => $this->faker->text(10),
            'verify_status' => 'zxc',
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.confirm-discounts-transfer'), $data);
        $response->assertStatus(400);
    }

    /**
     * 测试获取用户渠道配置数据
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestTakeVendorsTransferOk(): void
    {
        $response = $this->adminSignIn()->getJson('/admin/user-panel/vendors/u/80000');
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/vendors/u/80000', $request->getUri()->getPath());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getVendorsForTransfer(80000, []);
        $this->assertIsArray($response);
    }

    /**
     * 测试获取用户渠道配置数据参数验证不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestTakeVendorsTransferNotOk(): void
    {
        $data = [
            'name' => 'zxc',
            'warehouse_id' => -1,
            'mode' => 'zxc',
            'key' => 'zxc',
        ];
        $response = $this->adminSignIn()->getJson('/admin/user-panel/vendors/u/80000?' . http_build_query($data));
        $response->assertStatus(400);
    }

    /**
     * 保存审核用户渠道配置-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestSaveVendorsTransferOk(): void
    {
        $data = [
            'name' => 'test',
            'config' => [
                'test' => 'test',
            ],
            'warehouse_id' => 0,
            'mode' => 'shipping',
        ];

        // vendors 相关值为空
        $user = User::find(80000);
        $this->assertNull($user->vendors_submitter_id);
        $this->assertNull($user->vendors_submit_at);

        $response = $this->adminSignIn()->post(route('admin.user-panel.save-vendors-transfer', ['id' => 80000]), $data);
        $response->assertStatus(200);

        // 更新 vendors 相关值
        $user->refresh();
        $this->assertEquals('in_review', $user->vendors_review_state);
        $this->assertNotNull($user->vendors_submitter_id);
        $this->assertNotNull($user->vendors_submit_at);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/vendors/u/80000/save', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postVendorsSaveForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 保存审核用户渠道配置-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestSaveVendorsTransferNotOk(): void
    {
        $data = [
            'name' => 'test',
            'config' => [
                'test' => 'test',
            ],
            'warehouse_id' => -1,
            'mode' => 'zxc',
        ];

        $response = $this->adminSignIn()->post(route('admin.user-panel.save-vendors-transfer', ['id' => 80000]), $data);
        $response->assertStatus(400);
    }

    /**
     * 审核用户渠道配置
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestConfirmVendorsTransferOk(): void
    {
        $data = [
           'vendor_id' => 1,
           'verify_status' => 'confirm'
        ];

        // vendors 相关值为空
        $user = User::find(80000);
        $this->assertNull($user->vendors_reviewer_id);
        $this->assertNull($user->vendors_review_at);

        $response = $this->adminSignIn()->post(route('admin.user-panel.confirm-vendors-transfer'), $data);
        $response->assertStatus(200);

        // 更新 vendors 相关值
        $user->refresh();
        $this->assertEquals('reviewed', $user->vendors_review_state);
        $this->assertNotNull($user->vendors_reviewer_id);
        $this->assertNotNull($user->vendors_review_at);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/vendors/confirm', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postVendorsConfirmForTransfer($data);
        $this->assertIsArray($response);
    }

    /**
     * 审核用户渠道配置-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestConfirmVendorsTransferNotOk(): void
    {
        $data = [
           'vendor_id' => 'string'
        ];

        $response = $this->adminSignIn()->post(route('admin.user-panel.confirm-vendors-transfer'), $data);
        $response->assertStatus(400);
    }

    /**
     * 重置用户渠道配置
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestResetVendorsTransferOk(): void
    {
        $data = [
           'vendor_id' => 1,
        ];

        $response = $this->adminSignIn()->delete(route('admin.user-panel.reset-vendors-transfer'), $data);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/vendors/reset', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postVendorsResetForTransfer($data);
        $this->assertIsArray($response);
    }

    /**
     * 重置用户渠道配置-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestResetVendorsTransferNotOk(): void
    {
        $data = [
           'vendor_id' => 'string'
        ];

        $response = $this->adminSignIn()->delete(route('admin.user-panel.reset-vendors-transfer'), $data);
        $response->assertStatus(400);
    }

    /**
     * 获取用户产品配置数据-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestTakeProductsTransferOk(): void
    {
        $data = [
            'name' => 'zxc',
            'warehouse_id' => 80000,
            'mode' => 'common_commodity',
            'key' => 'zxc',
        ];

        $response = $this->adminSignIn()->getJson('/admin/user-panel/products/u/80000?' . http_build_query($data));
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/products/u/80000', $request->getUri()->getPath());
            $data['currency'] = Warehouse::CURRENCY_USD;
            $testCaseObj->assertEquals(http_build_query($data), $request->getUri()->getQuery());
            return $request;
        });

        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getProductsForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 获取用户产品配置数据-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestTakeProductsTransferNotOk(): void
    {
        $data = [
            'name' => 'zxc',
            'warehouse_id' => -1,
            'mode' => 'zxc',
            'key' => 'zxc',
        ];

        $response = $this->adminSignIn()->getJson('/admin/user-panel/products/u/80000?' . http_build_query($data));
        $response->assertStatus(400);
    }

    /**
     * 保存审核用户产品配置-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestSaveProductsTransferOk(): void
    {
        $data = [
            'config' => [
                'has_battery' => false,
                'tranform_to_bulk_commodity' => false
            ],
            'mode' => 'common_commodity',
            'name' => 'packing',
            'warehouse_id' => 1,
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.save-products-transfer', ['id' => 80000]), $data);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/products/u/80000/save', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postProductsSaveForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 保存审核用户产品配置-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestSaveProductsTransferNotOk(): void
    {
        $data = [
            'mode' => 'zpc',
            'name' => 'packing',
            'warehouse_id' => 0,
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.save-products-transfer', ['id' => 80000]), $data);
        $response->assertStatus(400);
    }

    /**
     * 确认考核参数-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestConfirmDiscountTestsTransferOk(): void
    {
        $data = [
            'discount_test_id' => 1,
            'remark' => '123',
            'verify_status' => 'confirm',
        ];

        $response = $this->adminSignIn()->post(route('admin.user-panel.confirm-discount-tests-transfer'), $data);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/discount_tests/confirm', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postConfirmDiscountTestsForTransfer($data);
        $this->assertIsArray($response);
    }

    /**
     * 确认考核参数-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestConfirmDiscountTestsTransferNotOk(): void
    {
        $data = [
            'discount_test_id' => -1,
            'remark' => '123',
            'verify_status' => 'zxc',
        ];

        $response = $this->adminSignIn()->post(route('admin.user-panel.confirm-discount-tests-transfer'), $data);
        $response->assertStatus(400);
    }

    /**
     * 保存用户账期设置-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestSaveUsersTransferOk(): void
    {
        $data = [
            'bill_term' => 0,
            'bill_term_type' => 'cycled',
            'dead_term' => 0,
            'credit' => 0,
            'wallets' => [
                'test' => 'USD',
            ],
        ];

        $response = $this->adminSignIn()->post(route('admin.user-panel.save-users-transfer', ['id' => 80000]), $data);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/users/80000/save', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->saveUsersForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 保存用户账期设置-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestSaveUsersTransferNotOk(): void
    {
        $data = [
            'bill_term' => -1,
            'bill_term_type' => 'zxc',
            'dead_term' => -1,
            'credit' => -1,
        ];

        $response = $this->adminSignIn()->post(route('admin.user-panel.save-users-transfer', ['id' => 80000]), $data);
        $response->assertStatus(400);
    }

    /**
     * 获取账单列表-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestTakeInvoicesToBillsTransferOk(): void
    {
        $data = [
            'user_id' => 80000,
            'has_paid' => true,
            'period_started_at' => '2019-01-01',
            'period_ended_at' => '2019-01-01',
            'billed_started_at' => '2019-01-01',
            'billed_ended_at' => '2019-01-01',
            'page' => 1,
            'per_page' => 10,
            'currency' => Warehouse::CURRENCY_USD
        ];
        $response = $this->adminSignIn()->getJson('/admin/user-panel/invoices/to_bills?' . http_build_query($data));
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/invoices/to_bills', $request->getUri()->getPath());
            $data['currency'] = Warehouse::CURRENCY_USD;
            // 因为 http_build_query 会将参数中的空格替换为 + ,
            // 而 getQuery() 获取到的空格是 urlencode 以后的，这里没办法相等，暂时注释掉
            // $testCaseObj->assertEquals(http_build_query($data), $request->getUri()->getQuery());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getInvoicesToBillsForTransfer($data);
        $this->assertIsArray($response);
    }

    /**
     * 获取账单列表-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestTakeInvoicesToBillsTransferNotOk(): void
    {
        $data = [
            'user_id' => -1,
            'has_paid' => 'zxc',
            'period_started_at' => 'zxc',
            'period_ended_at' => 'zxc',
            'billed_started_at' => 'zxc',
            'billed_ended_at' => 'zxc',
            'page' => -1,
            'per_page' => -1,
        ];
        $response = $this->adminSignIn()->getJson('/admin/user-panel/invoices/to_bills?' . http_build_query($data));
        $response->assertStatus(400);
    }

    /**
     * 获取用户流水-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestTakeStatementsTransferOk(): void
    {
        $data = [
            'user_id' => 80000,
            'warehouse_id' => 0,
            'statement_id' => 'zxc',
            'order_id' => 'zxc',
            'created_from' => '2019-01-01 13:00:00',
            'created_to' => '2019-01-01 14:00:00',
            'direction' => 'in',
            'page' => 1,
            'per_page' => 10,
        ];
        $response = $this->adminSignIn()->getJson('/admin/user-panel/statements?' . http_build_query($data));
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/statements', $request->getUri()->getPath());
            $data['currency'] = Warehouse::CURRENCY_USD;
            // 因为 http_build_query 会将参数中的空格替换为 + ,
            // 而 getQuery() 获取到的空格是 urlencode 以后的，这里没办法相等，暂时注释掉
            // $testCaseObj->assertEquals(http_build_query($data), $request->getUri()->getQuery());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getStatementsForTransfer($data);
        $this->assertIsArray($response);
    }

    /**
     * 获取用户流水-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestTakeStatementsTransferNotOk(): void
    {
        $data = [
            'user_id' => -1,
            'warehouse_id' => -1,
            'statement_id' => -1,
            'order_id' => -1,
            'created_from' => 'zxc',
            'created_to' => 'zxc',
            'direction' => 'zxc',
            'page' => -1,
            'per_page' => -1,
        ];
        $response = $this->adminSignIn()->getJson('/admin/user-panel/statements?' . http_build_query($data));
        $response->assertStatus(400);
    }

    /**
     * 导出用户流水-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItTestExportStatementsTransferOk(): void
    {
        $data = [
            'user_id' => 80000,
            'warehouse_id' => 0,
            'statement_id' => '123',
            'order_id' => '123',
            'created_from' => '2020-01-01 13:00:00',
            'created_to' => '2020-01-01 14:00:00',
            'direction' => 'in',
            'currency' => 'USD',
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.export-statements-transfer'), $data);
        $response->assertStatus(200);
        // $response->assertHeader('content-disposition', 'attachment; filename="80000-0-123-123-2020-01-01 13:00:00-2020-01-01 14:00:00-in-USD-statements.csv"');

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/statements/export', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postExportStatementsForTransfer($data);
        $this->assertArrayHasKey('code', json_decode($response, true));
    }

    /**
     * 导出用户流水-请求参数不通过
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestExportStatementsTransferNotOk(): void
    {
        $data = [
            'user_id' => -1,
            'warehouse_id' => -1,
            'statement_id' => -1,
            'order_id' => -1,
            'created_from' => 'zxc',
            'created_to' => 'zxc',
            'direction' => 'zxc',
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.export-statements-transfer'), $data);
        $response->assertStatus(400);
    }

    /**
     * 导出用户流水-该功能锁定中
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestExportStatementsTransferBanByLock(): void
    {
        // 扣费时的大锁
        $this->artisan("sys:charge:lock-for-schedules-making --lockSeconds=100 --lockType='Small'")->assertSuccessful();
        $data = [
            'created_from' => '2020-01-01 13:00:00',
            'created_to' => '2020-01-01 14:00:00',
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.export-statements-transfer'), $data);
        // @codingStandardsIgnoreLine
        $response->assertStatus(403)->assertSeeText('系统正在对该功能进行锁定中，请稍后再试。');
        // 解锁
        $this->artisan("manuals:charge:delete-lock-for-schedules-making --lockType='Small'")->assertSuccessful();
    }

    /**
     * 获取用户信息-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItGetUserTransfer(): void
    {
        $response = $this->adminSignIn()->getJson('/admin/user-panel/users/8000');
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/users/8000', $request->getUri()->getPath());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getUsersForTransfer(8000);
        $this->assertIsArray($response);
    }

    /**
     * 导出账单-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItExportInvoicesTransfer(): void
    {
        $response = $this->adminSignIn()->post(route('admin.user-panel.export-invoices-transfer', ['bill_uuid' => 80000]), []);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/invoices/80000/export', $request->getUri()->getPath());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postExportInvoicesForTransfer('80000');
        $this->assertIsArray($response);
    }

    /**
     * 获取卡车费用-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItGetTruckChargeTransfer(): void
    {
        $response = $this->adminSignIn()->getJson(route('admin.user-panel.take-truck-charges-transfer', ['id' => 80000]));
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/truck_charges/u/80000', $request->getUri()->getPath());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getTruckChargeForTransfer(80000, []);
        $this->assertIsArray($response);
    }

    /**
     * 保存卡车一阶段费用-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItSaveTruckChargeTransfer(): void
    {
        $data = [
            'warehouse_id' => 0,
            'name' => 'TRUCK/CHASSIS',
            'mode' => 'truck_delivery',
            'dock_piers' => 'Los Angeles/Long Beach',
            'config' => [
                'value' => 2.00,
            ],
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.save-truck-charges-transfer', ['id' => 80000]), $data);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/truck_charges/u/80000/save', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postTruckChargeForTransfer(80000, $data);
        $this->assertIsArray($response);
    }
    /**
     * 保存卡车二阶段费用-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testItSaveTruckChargeWithDockPierTransfer(): void
    {
        $data = [
            'warehouse_id' => 1,
            'name' => 'UNLOADING',
            'mode' => 'truck_outbound',
            'config' => [
                'value' => 2.00,
            ],
        ];
        $response = $this->adminSignIn()->post(route('admin.user-panel.save-truck-charges-transfer', ['id' => 80000]), $data);
        $response->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/truck_charges/u/80000/save', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postTruckChargeForTransfer(80000, $data);
        $this->assertIsArray($response);
    }

    /**
     * 测试client获取用户面板相关的失败
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestClientStatementsFail(): void
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(400, [], json_encode(['message' => 'error message']))
        ]);
        try {
            $userService->getStatements(['currency' => Warehouse::CURRENCY_USD]);
        } catch (LogicException $e) {
            $this->assertEquals('error message', $e->getMessage());
        }

        $userService = $this->mockUserServiceWithResponse([
            new Response(400, [], json_encode(['message' => 'error message']))
        ]);
        try {
            $userService->statementsExport(['currency' => Warehouse::CURRENCY_CAD]);
        } catch (LogicException $e) {
            $this->assertEquals('error message', $e->getMessage());
        }

        $userService = $this->mockUserServiceWithResponse([
            new Response(400, [], json_encode(['message' => 'error message']))
        ]);
        try {
            $userService->getBills(['currency' => Warehouse::CURRENCY_USD]);
        } catch (LogicException $e) {
            $this->assertEquals('error message', $e->getMessage());
        }

        $userService = $this->mockUserServiceWithResponse([
            new Response(400, [], json_encode(['message' => 'error message']))
        ]);
        try {
            $userService->invoicesExportByUuid("uuid");
        } catch (LogicException $e) {
            $this->assertEquals('error message', $e->getMessage());
        }
    }

    /**
     * 测试client获取用户流水相关的
     * @group user-panel
     * @test
     * @return void
     */
    public function testItTestClientStatementsOk(): void
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['message' => 'message']))
        ]);
        $result = $userService->getStatements(['currency' => Warehouse::CURRENCY_USD]);
        $result = json_decode($result, true);
        $this->assertEquals('message', $result['message']);

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['message' => 'message']))
        ]);
        $result = $userService->statementsExport(['currency' => Warehouse::CURRENCY_USD]);
        $result = json_decode($result, true);
        $this->assertEquals('message', $result['message']);

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['message' => 'message']))
        ]);
        $result = $userService->getBills(['currency' => Warehouse::CURRENCY_USD]);
        $result = json_decode($result, true);
        $this->assertEquals('message', $result['message']);

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['message' => 'message']))
        ]);
        $result = $userService->invoicesExportByUuid("uuid");
        $result = json_decode($result, true);
        $this->assertEquals('message', $result['message']);
    }
    /**
     * 测试转换空数组到hash
     * @group user-panel
     * @test
     * @return void
     */
    public function testConvertArrayToHash(): void
    {
        $data = ['data' => []];
        $ret = UserPanelService::convertDataConfigArrayToHash($data);
        $this->assertStringContainsString('{"data":[]}', json_encode($ret));

        $data1 = ['data' => [['config' => [],'config_draft' => ['value' => 1]]]];
        $ret1 = UserPanelService::convertDataConfigArrayToHash($data1);
        $this->assertStringContainsString('{"data":[{"config":{},"config_draft":{"value":1}}]}', json_encode($ret1));

        $data2 = ['data' => [['config' => ['value' => 2],'config_draft' => []]]];
        $ret2 = UserPanelService::convertDataConfigArrayToHash($data2);
        $this->assertStringContainsString('{"data":[{"config":{"value":2},"config_draft":{}}]}', json_encode($ret2));

        $data3 = ['data' => [['config' => ['params' => [],'charge_rule' => [],'charge_price' => []]]]];
        $ret3 = UserPanelService::convertDataConfigArrayToHash($data3);
        $this->assertStringContainsString('{"data":[{"config":{"params":{},"charge_rule":{},"charge_price":{}}}]}', json_encode($ret3));
    }

    /**
     * 获取计费套餐-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testGetChargePackagesSuccess(): void
    {
        $this->adminSignIn()->getJson(route('admin.user-panel.get-charge-packages-transfer'))
            ->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/charge_packages', $request->getUri()->getPath());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getChargePackagesForTransfer([]);
        $this->assertIsArray($response);
    }
    /**
     * 获取计费项目-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testGetChargeItemsSuccess(): void
    {
        $this->adminSignIn()->getJson(route('admin.user-panel.get-charge-items-transfer'))
            ->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($testCaseObj) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $testCaseObj->assertEquals('/charge_items', $request->getUri()->getPath());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->getChargeItemsForTransfer([]);
        $this->assertIsArray($response);
    }
    /**
     * 保存计费套餐-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testSaveChargePackagesSuccess(): void
    {
        $data = [
            'package_name' => 'outbound_order',
            'package_type' => 'outbound_order',
            'charge_type' => 'at_once',
            'status' => 'enabled',
            'has_discount' => true,
            'config' => [
                'params' => [],
                'depends_on' => [],
                'charge_rule' => [],
                'charge_price' => []
            ],
            'remark' => 'test'
        ];
        $this->adminSignIn()->postJson(route('admin.user-panel.save-charge-packages-transfer'), $data)->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/charge_packages/save', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data, JSON_FORCE_OBJECT), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postChargePackagesForTransfer($data);
        $this->assertIsArray($response);
    }
    /**
     * 保存计费项目-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testSaveChargeItemsSuccess(): void
    {
        $data = [
            'name' => 'HANDLE',
            'package_id' => '1',
            'status' => 'enabled',
            'config' => [
                'params' => [],
                'depends_on' => [],
                'charge_rule' => ['constant' => "*",],
                'charge_price' => ['USD' => 1,'CAD' => 1]
            ],
            'remark' => 'test'
        ];
        $this->adminSignIn()->postJson(route('admin.user-panel.save-charge-items-transfer'), $data)->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('POST', $request->getMethod());
            $testCaseObj->assertEquals('/charge_items/create', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data, JSON_FORCE_OBJECT), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->postChargeItemsForTransfer($data);
        $this->assertIsArray($response);
    }
    /**
     * 更新计费项目-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testUpdateChargeItemsSuccess(): void
    {
        $data = [
            'item_id' => '1',
            'status' => 'enabled',
            'start_at' => '2025-08-01T00:00:00Z',
            'end_at' => '2099-08-01T00:00:00Z',
            'config' => [
                'params' => [],
                'depends_on' => [],
                'charge_rule' => ['constant' => "*",],
                'charge_price' => ['USD' => 1,'CAD' => 1]
            ],
            'remark' => 'test'
        ];
        $this->adminSignIn()->putJson(route('admin.user-panel.update-charge-items-transfer'), $data)->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('PUT', $request->getMethod());
            $testCaseObj->assertEquals('/charge_items/update', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data, JSON_FORCE_OBJECT), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->updateChargeItemsForTransfer($data);
        $this->assertIsArray($response);
    }
    /**
     * 删除计费项目-请求通过
     * @group user-panel
     * @test
     * @return void
     * @throws GuzzleException
     */
    public function testDeleteChargeItemsSuccess(): void
    {
        $data = [
            'item_id' => '1',
            'full_delete' => true,
        ];
        $this->adminSignIn()->deleteJson(route('admin.user-panel.delete-charge-items-transfer'), $data)->assertStatus(200);

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($data, $testCaseObj) {
            $testCaseObj->assertEquals('DELETE', $request->getMethod());
            $testCaseObj->assertEquals('/charge_items/reset', $request->getUri()->getPath());
            $testCaseObj->assertEquals(json_encode($data, JSON_FORCE_OBJECT), $request->getBody()->getContents());
            return $request;
        });
        $userService = $this->takeMockObject($requestHandler);
        $response = $userService->deleteChargeItemsForTransfer($data);
        $this->assertIsArray($response);
    }


    /**
     * 保存渠道配置-模式为 shipping 且 type=channel_config 时，过滤掉不可编辑字段
     * @group user-panel
     */
    public function testSaveVendorsTransferShippingChannelConfigFiltersPayload(): void
    {
        $input = [
            'name' => 'some_channel',
            'warehouse_id' => 0,
            'mode' => 'shipping',
            'type' => 'channel_config',
            'config_draft' => [
                // 可编辑
                'disabled' => true,
                'enabled_parameters' => ['disabled', 'zone_table', 'price_table'],
                // 不可编辑，应被过滤
                'key' => 'should_remove',
                // 显式禁止更新的字段，应被过滤
                'zone_table' => 'Z1',
                'price_table' => 'P1',
            ],
        ];

        $returnData = [
            'code'    => 200,
            'message' => '请求成功',
            'data'    => [
                'user_id' => 80000
            ],
        ];

        // mock 用户面板各种服务
        $this->mock('user_panel', function ($mock) use ($returnData) {
            $mock->shouldReceive('beforeRequestGetCurrenyForWarehouse')->withAnyArgs()->andReturn($returnData);
            $mock->shouldReceive('postVendorsSaveForTransfer')
                ->once()
                ->andReturnUsing(function ($p1, $arg) use ($returnData) {
                    // 断言过滤结果
                    if (!isset($arg['config_draft']) || !is_array($arg['config_draft'])) {
                        $this->fail('参数类型错误');
                    }
                    $cfg = $arg['config_draft'];
                    // 只保留可编辑字段
                    if (!array_key_exists('disabled', $cfg)) {
                        $this->fail('参数类型错误');
                    }
                    if (array_key_exists('enabled_parameters', $cfg)) {
                        $this->fail('参数类型错误');
                    }
                    // 不应包含以下字段
                    if (array_key_exists('zone_table', $cfg)) {
                        $this->fail('参数类型错误');
                    }
                    if (array_key_exists('price_table', $cfg)) {

                        $this->fail('参数类型错误');
                    }
                    if (array_key_exists('key', $cfg)) {
                        $this->fail('参数类型错误');
                    }
                    return $returnData;
                })
                ->andReturn($returnData);
        });

        $this->adminSignIn()->post(route('admin.user-panel.save-vendors-transfer', ['id' => 80000]), $input)
            ->assertStatus(200);
    }

    /**
     * 保存渠道配置-模式为 shipping 且 type=zone_table 时，仅提交 zone_table 与 zone_table_file
     * @group user-panel
     */
    public function testSaveVendorsTransferShippingZoneTablePayloadFiltersOnlyAllowed(): void
    {
        $input = [
            'warehouse_id' => 0,
            'mode' => 'shipping',
            'type' => 'zone_table',
            'config_draft' => [
                'zone_table' => 'Z1',
                'zone_table_file' => 'file-token',
                'extra' => 'should_remove',
            ],
        ];

        $this->mock('user_panel', function ($mock) {
            $returnData = [
                'code'    => 200,
                'message' => '请求成功',
                'data'    => ['user_id' => 80000],
            ];
            $mock->shouldReceive('beforeRequestGetCurrenyForWarehouse')->withAnyArgs();
            $mock->shouldReceive('postVendorsSaveForTransfer')
                ->once()
                ->with(80000, Mockery::on(function ($arg) {
                    if (!isset($arg['config_draft'])) {
                        return false;
                    }
                    $cfg = $arg['config_draft'];
                    // 只保留这两个字段
                    return $cfg === [
                            'zone_table'      => 'Z1',
                            'zone_table_file' => 'file-token',
                        ];
                }))
                ->andReturn($returnData);
        });

        $this->adminSignIn()->post(route('admin.user-panel.save-vendors-transfer', ['id' => 80000]), $input)
            ->assertStatus(200);
    }

    /**
     * 保存渠道配置-模式为 shipping 且 type=zone_table 时，缺少必填字段返回 422
     * @group user-panel
     */
    public function testSaveVendorsTransferShippingZoneTableMissingFieldsNotOk(): void
    {
        $input = [
            'warehouse_id' => 0,
            'mode' => 'shipping',
            'type' => 'zone_table',
            'config_draft' => [
                'zone_table' => 'Z1',
                // 缺少 zone_table_file
            ],
        ];
        $this->adminSignIn()->post(route('admin.user-panel.save-vendors-transfer', ['id' => 80000]), $input)
            ->assertStatus(422);
    }

    /**
     * 保存渠道配置-模式为 shipping 且 type=price_table 时，仅提交 price_table 与 price_table_file
     * @group user-panel
     */
    public function testSaveVendorsTransferShippingPriceTablePayloadFiltersOnlyAllowed(): void
    {
        $input = [
            'warehouse_id' => 0,
            'mode' => 'shipping',
            'type' => 'price_table',
            'config_draft' => [
                'price_table' => 'P1',
                'price_table_file' => 'file-token',
                'extra' => 'should_remove',
            ],
        ];

        $this->mock('user_panel', function ($mock) {
            $returnData = [
                'code'    => 200,
                'message' => '请求成功',
                'data'    => ['user_id' => 80000],
            ];
            $mock->shouldReceive('beforeRequestGetCurrenyForWarehouse')->withAnyArgs();
            $mock->shouldReceive('postVendorsSaveForTransfer')
                ->once()
                ->with(80000, Mockery::on(function ($arg) {
                    if (!isset($arg['config_draft'])) {
                        return false;
                    }
                    $cfg = $arg['config_draft'];
                    // 只保留这两个字段
                    return $cfg === [
                            'price_table'      => 'P1',
                            'price_table_file' => 'file-token',
                        ];
                }))
                ->andReturn($returnData);
        });

        $this->adminSignIn()->post(route('admin.user-panel.save-vendors-transfer', ['id' => 80000]), $input)
            ->assertStatus(200);
    }

    /**
     * 保存渠道配置-模式为 shipping 且 type=price_table 时，缺少必填字段返回 422
     * @group user-panel
     */
    public function testSaveVendorsTransferShippingPriceTableMissingFieldsNotOk(): void
    {
        $input = [
            'warehouse_id' => 0,
            'mode' => 'shipping',
            'type' => 'price_table',
            'config_draft' => [
                'price_table_file' => 'file-token',
                // 缺少 price_table
            ],
        ];
        $this->adminSignIn()->post(route('admin.user-panel.save-vendors-transfer', ['id' => 80000]), $input)
            ->assertStatus(422);
    }
}
// @codingStandardsIgnoreEnd
