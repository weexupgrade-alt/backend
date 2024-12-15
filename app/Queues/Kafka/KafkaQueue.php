<?php

namespace App\Queues\Kafka;

use App\Jobs\Kafka\KafkaJob;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Queue\Queue;

class KafkaQueue extends Queue implements QueueContract
{
    protected $consumer;
    protected $producer;

    // 每次消费1000个kafka消息，然后重启 queue worker
    private $limit = 1000;
    private $current = 0;

    public function __construct($producer, $consumer)
    {
        $this->producer = $producer;
        $this->consumer = $consumer;
    }

    public function size($queue = null)
    {
        return 1;
    }

    public function push($job, $data = '', $queue = null)
    {

        $topic = $this->producer->newTopic($queue ?? env('KAFKA_QUEUE'));
        $message = array();
        $message['job'] = serialize($job);
        /** @var KafkaJob $job */
        $message['data'] = $job->data;

        $topic->produce(RD_KAFKA_PARTITION_UA, 0, json_encode($message));
        $this->producer->flush(1000);
        return null;
    }

    public function pushRaw($payload, $queue = null, array $options = [])
    {
        return null;
    }

    public function later($delay, $job, $data = '', $queue = null)
    {
        return null;
    }

    /**
     * @psalm-suppress InvalidReturnType
     */
    public function pop($queue = null)
    {

        $this->consumer->subscribe([$queue]);
        while ($this->current < $this->limit) {
            try {
                $message = $this->consumer->consume(120 * 1000);
                switch ($message->err) {
                    case RD_KAFKA_RESP_ERR_NO_ERROR:
                        //处理任务
                        $this->current++;
                        \App\Helper::writeLog("kafka_queue", $this->current . "/" . $this->limit . "|" . $message->offset);
                        $payload = json_decode($message->payload);

                        if (isset($payload->job)) {
                            /** @var KafkaJob $job */
                            $job = unserialize($payload->job);
                            if (isset($payload->data)) {
                                $job->data = $payload->data;
                            }
                            $job->handle();
                            \App\Helper::writeLog("kafka_queue", "job handled");
                        }
                        break;
                    case RD_KAFKA_RESP_ERR__PARTITION_EOF:
                        \App\Helper::writeLog("kafka_queue", "No more messages");
                        break;
                    case RD_KAFKA_RESP_ERR__TIMED_OUT:
                        \App\Helper::writeLog("kafka_queue", "Timed out");
                        break;
                    default:
                        \App\Helper::writeLog("kafka_queue", $message->err);
                        break;
                }
            } catch (\Exception $e) {
                \App\Helper::writeLog("kafka_queue", "exception:" . $e->getMessage());
            }
        }
        \App\Helper::writeLog("kafka_queue", "queue worker exited");
        exit(0);
    }
}
