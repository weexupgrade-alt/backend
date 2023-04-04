<?php

use Tests\TestCase;
use App\Queues\Kafka\KafkaConnector;
use App\Queues\Kafka\KafkaQueue;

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
