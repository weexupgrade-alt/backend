<?php

namespace App\Services\Global\LoadBalancer;

use InvalidArgumentException;

/**
 * 负载均衡工厂类
 */
class LoadBalancerFactory
{
    public static function create(string $type, array $servers)
    {
        return match ($type) {
            //加权随机算法
            'weighted_random' => new WeightedRandomBalancer($servers),
            //平滑加权轮询算法
            'smooth_weighted' => new SmoothWeightedBalancer($servers),
            //一致性哈希算法
            'consistent_hash' => new ConsistentHashBalancer($servers),
            default => throw new InvalidArgumentException("Invalid load balancer type: $type"),
        };
    }
}
