<?php

namespace App\Services\Global\LoadBalancer;

/**
 * 平滑加权轮询算法
 */
class SmoothWeightedBalancer implements LoadBalancerInterface
{
    private array $servers;
    private int $totalWeight = 0;

    public function __construct(array $servers)
    {
        $this->servers = $servers;
        $this->totalWeight = array_sum(array_column($servers, 'weight'));

        foreach ($this->servers as &$server) {
            $server['current_weight'] = 0;
        }
    }

    public function getServer(string $key = null): string
    {
        $bestServer = null;

        foreach ($this->servers as &$server) {
            $server['current_weight'] += $server['weight'];

            if ($bestServer === null || $server['current_weight'] > $bestServer['current_weight']) {
                $bestServer = &$server;
            }
        }

        $bestServer['current_weight'] -= $this->totalWeight;
        return $bestServer['host'];
    }
}
