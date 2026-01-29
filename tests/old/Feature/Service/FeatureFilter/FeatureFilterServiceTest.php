<?php

namespace Tests\Feature\Service\FeatureFilter;

use App\AdminUser;
use App\Services\Global\QueryFilter\FeatureFilter\FeatureFilterService;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Tests\old\FeatureTestCase;

class FeatureFilterServiceTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 测试加币访问卡车地址不符合条件的验证
     * @return void
     */
    public function testCurrencyCadSuccess()
    {
        //USA不符合，不需要拦截
        $symfonyRequest = SymfonyRequest::create(
            "/truck-service",
            "GET",
            ["warehouse_id" => "1"],
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $nextRet = $featureFilterService->resolve();
        $this->assertTrue($nextRet);

        //地址不符合，不需要拦截
        $warehouse = factory(Warehouse::class)->create(["currency" => Warehouse::CURRENCY_CAD]);
        $symfonyRequest = SymfonyRequest::create(
            "admin/truck/piers",
            "GET",
            ["warehouseId" => $warehouse->id],
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $nextRet = $featureFilterService->resolve();
        $this->assertTrue($nextRet);
    }

    /**
     * @group testCurrencyCadFailed
     * 测试加币访问卡车地址符合被拦截的场景
     * @return void
     */
    public function testCurrencyCadFailed()
    {
        //加币访问卡车被拒绝
        $warehouse = factory(Warehouse::class)->create(["currency" => Warehouse::CURRENCY_CAD]);
        $symfonyRequest = SymfonyRequest::create(
            "/truck-service",
            "GET",
            ["warehouse_id" => $warehouse->id],
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $nextRet = $featureFilterService->resolve();
        $this->assertEquals(422, $nextRet->getStatusCode());
    }

    public function testResolveFilter()
    {
        $symfonyRequest = SymfonyRequest::create(
            "/truck-service",
            "GET",
            ["warehouse_id" => "1"],
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $config = [
            "filter" => [
                "warehouse_filter" => ["warehouse_id" => 1]
            ]
        ];
        $return = $this->invokePrivateMethod($featureFilterService, "resolveFilter", [$config]);
        $this->assertTrue($return);
        $config["filter"]["warehouse_filter"]["warehouse_id"] = 2;
        $return = $this->invokePrivateMethod($featureFilterService, "resolveFilter", [$config]);
        $this->assertFalse($return);

        $config = [
            "filter" => [
                "warehouse_filter_fn" => fn() => true,
            ]
        ];
        $return = $this->invokePrivateMethod($featureFilterService, "resolveFilter", [$config]);
        $this->assertTrue($return);
        $config["filter"]["warehouse_filter_fn"] = fn() => false;
        $return = $this->invokePrivateMethod($featureFilterService, "resolveFilter", [$config]);
        $this->assertFalse($return);
    }

    public function testResolveFilterUser()
    {
        $adminUser = AdminUser::find(1);
        $token = auth()->login($adminUser);
        $symfonyRequest = SymfonyRequest::create(
            "/truck-service",
            "GET",
            [],
            [],
            [],
            ["HTTP_Authorization" => 'Bearer ' . $token]
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $config = [
            "filter" => [
                "user_filter" => ["user_id" => 1]
            ]
        ];
        $return = $this->invokePrivateMethod($featureFilterService, "resolveFilter", [$config]);
        $this->assertTrue($return);
        $config["filter"]["user_filter"]["user_id"] = 80001;
        $return = $this->invokePrivateMethod($featureFilterService, "resolveFilter", [$config]);
        $this->assertFalse($return);
    }

    public function testResolveAccessibleReject()
    {
        $symfonyRequest = SymfonyRequest::create(
            "admin/bulk-outbound-orders/123/get-labels",
            "GET",
            [],
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $config = [
            "accessible" => [
                "route" => [
                    "allow" => [],
                    "reject" => ["admin/bulk-outbound-orders/*"],
                ],
            ],
            "response" => [
                "message" => "error",
                "code" => 422,
            ]
        ];
        $return = $this->invokePrivateMethod($featureFilterService, "resolveAccessible", [$config]);
        $this->assertEquals(422, $return->getStatusCode());
        $context = json_decode($return->getContent(), true);
        $this->assertEquals("error", $context["message"]);
        $this->assertEquals(422, $context["code"]);

        $symfonyRequest = SymfonyRequest::create(
            "/truck-service",
            "GET",
            [],
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $return = $this->invokePrivateMethod($featureFilterService, "resolveAccessible", [$config]);
        $this->assertTrue($return);

        $config['accessible']['route']["reject"] = fn() => true;
        $return = $this->invokePrivateMethod($featureFilterService, "resolveAccessible", [$config]);
        $this->assertEquals(422, $return->getStatusCode());
        $config['accessible']['route']["reject"] = fn() => false;
        $return = $this->invokePrivateMethod($featureFilterService, "resolveAccessible", [$config]);
        $this->assertTrue($return);
    }

    public function testResolveAccessibleAllow()
    {
        $symfonyRequest = SymfonyRequest::create(
            "admin/bulk-outbound-orders/123/get-labels",
            "GET",
            [],
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $config = [
            "accessible" => [
                "route" => [
                    "allow" => ["admin/bulk-outbound-orders/*"],
                    "reject" => [],
                ],
            ],
            "response" => [
                "message" => "error",
                "code" => 422,
            ]
        ];
        $return = $this->invokePrivateMethod($featureFilterService, "resolveAccessible", [$config]);
        $this->assertTrue($return);

        $symfonyRequest = SymfonyRequest::create(
            "/truck-service",
            "GET",
            [],
        );
        $request = Request::createFromBase($symfonyRequest);
        $featureFilterService = new FeatureFilterService($request);
        $return = $this->invokePrivateMethod($featureFilterService, "resolveAccessible", [$config]);
        $this->assertEquals(422, $return->getStatusCode());
        $context = json_decode($return->getContent(), true);
        $this->assertEquals("error", $context["message"]);
        $this->assertEquals(422, $context["code"]);
        $config['accessible']['route']["allow"] = fn() => true;
        $return = $this->invokePrivateMethod($featureFilterService, "resolveAccessible", [$config]);
        $this->assertTrue($return);
        $config['accessible']['route']["allow"] = fn() => false;
        $return = $this->invokePrivateMethod($featureFilterService, "resolveAccessible", [$config]);
        $this->assertEquals(422, $return->getStatusCode());
    }
}
