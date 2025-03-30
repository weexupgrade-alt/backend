<?php

namespace App\Services\Global\LoadBalancer;

/**
 *
 * 加权随机算法
 */
class WeightedRandomBalancer implements LoadBalancerInterface
{
    private array $servers;

    public function __construct(array $servers)
    {
        $this->servers = $servers;
    }

    public function getServer(string $key = null): string
    {
        $totalWeight = array_sum(array_column($this->servers, 'weight'));
        $rand = mt_rand(1, $totalWeight);

        foreach ($this->servers as $server) {
            $rand -= $server['weight'];
            if ($rand <= 0) {
                return $server['host'];
            }
        }

        return $this->servers[array_key_first($this->servers)]['host'];
    }
}
