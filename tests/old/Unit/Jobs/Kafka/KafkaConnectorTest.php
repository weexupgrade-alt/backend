<?php

namespace Tests\old\Unit\Jobs\Kafka;

use App\Queues\Kafka\KafkaConnector;
use App\Queues\Kafka\KafkaQueue;
use Tests\old\TestCase;

class KafkaConnectorTest extends TestCase
{
    public function testConnect()
    {
        $config = [
            'bootstrap_servers' => 'kafka1:9092',
            'group_id' => 'test',
        ];
        $connector = new KafkaConnector();
        $this->assertInstanceOf(KafkaConnector::class, $connector);
        $queue = $connector->connect($config);
        $this->assertInstanceOf(KafkaQueue::class, $queue);
    }
}
