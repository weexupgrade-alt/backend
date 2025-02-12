<?php

namespace App\Services\LoadBalancer;

/**
 * 一致性哈希算法
 */
class ConsistentHashBalancer implements LoadBalancerInterface
{
    private array $nodes = [];
    private int $replicas;

    public function __construct(array $servers, int $replicas = 3)
    {
        $this->replicas = $replicas;

        foreach ($servers as $server) {
            $this->addNode($server['host']);
        }
    }

    private function addNode(string $node)
    {
        for ($i = 0; $i < $this->replicas; $i++) {
            $hash = crc32($node . "#$i");
            $this->nodes[$hash] = $node;
        }
        ksort($this->nodes);
    }

    public function getServer(string $key = null): string
    {
        if (empty($this->nodes)) {
            throw new \RuntimeException('No available servers');
        }

        $hash = crc32($key ?? uniqid());
        foreach ($this->nodes as $nodeHash => $node) {
            if ($hash <= $nodeHash) {
                return $node;
            }
        }

        return reset($this->nodes);
    }
}
