<?php

namespace App\Services\Global\LoadBalancer;

/**
 * 负载均衡器接口
 * 所有负载均衡算法都遵循相同的接口，以便于后续扩展
 */
interface LoadBalancerInterface
{
    public function getServer(string $key = null): string;
}
