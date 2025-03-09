<?php

namespace Tests\Api\V3;

use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiDefaultStrategy;
use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiERPDXMStrategy;
use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiUser80000Strategy;
use App\Http\Controllers\Api\V3\Strategy\StrategyManager;
use Tests\TestCase;

class StrategyManagerTest extends TestCase
{
    protected StrategyManager $strategyManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->strategyManager = new StrategyManager();
    }

    /**
     * 验证策略链加载逻辑是否符合 userId > IP > Pattern 的优先级。
     *
     * @return void
     * @throws \Exception
     * @group v3
     */
    public function testGetStrategiesReturnsCorrectStrategies()
    {
        $userId = '123';
        $ip = '192.168.1.1';
        $pattern = '/User/';

        $strategies = $this->strategyManager->getStrategies($userId, $ip, $pattern);

        $this->assertInstanceOf(V3ApiUser80000Strategy::class, $strategies[0]);
    }

    /**
     * 验证DXM erpName 命中
     *
     * @return void
     * @throws \Exception
     * @group v3
     */
    public function testGetStrategiesReturnsDefaultWhenNoMatch()
    {
        $userId = '123';
        $ip = '0.0.0.0';
        $pattern = '/NONO/';

        $strategies = $this->strategyManager->getStrategies($userId, $ip, $pattern, 'DXM');
        $this->assertCount(1, $strategies);
        // 断言 $strategies 里面有 V3ApiERPDXMStrategy
        $this->assertInstanceOf(V3ApiERPDXMStrategy::class, $strategies[0]);
    }
}
