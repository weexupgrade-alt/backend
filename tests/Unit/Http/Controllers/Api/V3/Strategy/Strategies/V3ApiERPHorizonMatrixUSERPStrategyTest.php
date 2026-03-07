<?php

namespace Tests\Unit\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiERPHorizonMatrixUSERPStrategy;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class V3ApiERPHorizonMatrixUSERPStrategyTest extends TestCase
{
    /**
     * @var V3ApiERPHorizonMatrixUSERPStrategy
     */
    protected V3ApiERPHorizonMatrixUSERPStrategy $strategy;

    public function setUp(): void
    {
        parent::setUp();
        $this->strategy = new V3ApiERPHorizonMatrixUSERPStrategy();
    }

    /**
     * 测试 白名单的路由访问
     */
    public function testModifyRequestSuccess()
    {
        // 模拟路由名称
        Route::shouldReceive('currentRouteName')
            ->once()
            ->andReturn('api.v3.warehouses.index');
        
        // 模拟环境为生产环境
        App::shouldReceive('environment')
            ->andReturn('production');

        $request = ['param' => 'value'];
        $result = $this->strategy->modifyRequest($request);

        $this->assertEquals($request, $result);

        // 模拟路由名称
        Route::shouldReceive('currentRouteName')
            ->once()
            ->andReturn('api.v3.unknown');

        // 模拟环境为生产环境
        App::shouldReceive('environment')
            ->andReturn('production');

        $this->expectException(ApiV3Exception::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('该接口暂未开放');

        $this->strategy->modifyRequest($request);

        // 模拟路由名称
        Route::shouldReceive('currentRouteName')
            ->once()
            ->andReturn('api.v3.unknown');

        // 模拟环境为开发环境
        App::shouldReceive('environment')
            ->andReturn('develop');

        $result = $this->strategy->modifyRequest($request);

        $this->assertEquals($request, $result);
    }

    /**
     * 测试 modifyResponse 方法
     */
    public function testModifyResponse()
    {
        $response = ['data' => 'test'];
        $result = $this->strategy->modifyResponse($response);

        $this->assertEquals($response, $result);
    }
}
