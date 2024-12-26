<?php

namespace Tests\Api\V3;

use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiDefaultStrategy;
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
     * @group v33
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
     * 验证在无匹配时返回默认策略
     *
     * @return void
     * @throws \Exception
     * @group v33
     */
    public function testGetStrategiesReturnsDefaultWhenNoMatch()
    {
        $userId = '123';
        $ip = '0.0.0.0';
        $pattern = '/NONO/';

        $strategies = $this->strategyManager->getStrategies($userId, $ip, $pattern);

        $this->assertCount(1, $strategies);
        $this->assertInstanceOf(V3ApiDefaultStrategy::class, $strategies[0]);
    }
}
