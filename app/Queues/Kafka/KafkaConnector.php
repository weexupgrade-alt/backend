<?php

namespace App\Queues\Kafka;

use App\Queues\Kafka\KafkaQueue;
use Illuminate\Queue\Connectors\ConnectorInterface;

class KafkaConnector implements ConnectorInterface
{
    public function connect(array $config)
    {
        $conf = new \RdKafka\Conf();

        $conf->set('bootstrap.servers', $config['bootstrap_servers']);
        \App\Helper::writeLog('kafka_debug', 'bootstrap_servers:' . $config['bootstrap_servers']);

        $producer = new \RdKafka\Producer($conf);
        \App\Helper::writeLog('kafka_debug', 'producer:' . json_encode($producer));
        $conf->set('group.id', $config['group_id']);
        \App\Helper::writeLog('kafka_debug', 'group_id:' . $config['group_id']);
        $conf->set('auto.offset.reset', 'earliest');

        $consumer = new \RdKafka\KafkaConsumer($conf);

        \App\Helper::writeLog('kafka_debug', 'consumer:' . json_encode($consumer));
        return new KafkaQueue($producer, $consumer);
    }
}
