<?php

namespace Tests\old\Unit\Services\LoadBalancer;

use App\Services\Global\LoadBalancer\LoadBalancerFactory;
use Tests\old\TestCase;

class LoadBalancerFactoryTest extends TestCase
{
    private array $servers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->servers = [
            ['host' => 'write', 'weight' => 7],
            ['host' => 'read', 'weight' => 3],
        ];
    }

    public function testCreateWeightedRandomBalancer()
    {
        $balancer = LoadBalancerFactory::create('weighted_random', $this->servers);
        $this->assertInstanceOf(\App\Services\Global\LoadBalancer\WeightedRandomBalancer::class, $balancer);
    }

    public function testCreateSmoothWeightedBalancer()
    {
        $balancer = LoadBalancerFactory::create('smooth_weighted', $this->servers);
        $this->assertInstanceOf(\App\Services\Global\LoadBalancer\SmoothWeightedBalancer::class, $balancer);
    }

    public function testCreateConsistentHashBalancer()
    {
        $balancer = LoadBalancerFactory::create('consistent_hash', $this->servers);
        $this->assertInstanceOf(\App\Services\Global\LoadBalancer\ConsistentHashBalancer::class, $balancer);
    }

    public function testInvalidBalancerThrowsException()
    {
        $this->expectException(\InvalidArgumentException::class);
        LoadBalancerFactory::create('invalid_type', $this->servers);
    }
}
