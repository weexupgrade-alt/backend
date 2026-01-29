<?php

namespace Tests\old\Unit\Services\LoadBalancer;

use App\Services\Global\LoadBalancer\SmoothWeightedBalancer;
use Tests\old\TestCase;

class SmoothWeightedBalancerTest extends TestCase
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

    public function testGetServer()
    {
        $balancer = new SmoothWeightedBalancer($this->servers);
        $server = $balancer->getServer();

        $this->assertContains($server, array_column($this->servers, 'host'));
    }

    public function testSmoothWeightedDistribution()
    {
        $balancer = new SmoothWeightedBalancer($this->servers);
        $results = array_fill_keys(array_column($this->servers, 'host'), 0);

        for ($i = 0; $i < 10; $i++) {
            $results[$balancer->getServer()]++;
        }

        $this->assertEquals(7, $results['write']);
        $this->assertEquals(3, $results['read']);
    }
}
