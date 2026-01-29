<?php

namespace Tests\old\Unit\Services\LoadBalancer;

use App\Services\Global\LoadBalancer\ConsistentHashBalancer;
use Tests\old\TestCase;

class ConsistentHashBalancerTest extends TestCase
{
    private array $servers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->servers = [
            ['host' => 'write', 'weight' => 1],
            ['host' => 'read', 'weight' => 1],
        ];
    }

    public function testGetServer()
    {
        $balancer = new ConsistentHashBalancer($this->servers);
        $server = $balancer->getServer('test_key');

        $this->assertContains($server, array_column($this->servers, 'host'));
    }

    public function testSameKeyGetsSameServer()
    {
        $balancer = new ConsistentHashBalancer($this->servers);
        $server1 = $balancer->getServer('user123');
        $server2 = $balancer->getServer('user123');

        $this->assertEquals($server1, $server2);
    }

    public function testDifferentKeysGetDifferentServers()
    {
        $balancer = new ConsistentHashBalancer($this->servers);
        $server1 = $balancer->getServer('userA');
        $server2 = $balancer->getServer('userB');

        $this->assertNotEquals($server1, $server2);
    }
}
