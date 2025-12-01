<?php

namespace Tests\old\Unit\Services\LoadBalancer;

use App\Services\Global\LoadBalancer\WeightedRandomBalancer;
use Tests\old\TestCase;

class WeightedRandomBalancerTest extends TestCase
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
        $balancer = new WeightedRandomBalancer($this->servers);
        $server = $balancer->getServer();

        $this->assertContains($server, array_column($this->servers, 'host'));
    }

    public function testDistributionRoughlyMatchesWeights()
    {
        $balancer = new WeightedRandomBalancer($this->servers);
        $results = array_fill_keys(array_column($this->servers, 'host'), 0);

        for ($i = 0; $i < 100; $i++) {
            $results[$balancer->getServer()]++;
        }

        $this->assertGreaterThan($results['read'], $results['write']);
    }
}
