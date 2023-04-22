<?php

namespace App\Providers;

use App\Queues\Kafka\KafkaConnector;
use Illuminate\Support\ServiceProvider;

class KafkaServiceProvider extends ServiceProvider
{
    public function boot()
    {
        $manager = $this->app['queue'];
        \App\Helper::writeLog('kafka_debug', 'init Kafka connector');
        $manager->addConnector('kafka', function () {
            return new KafkaConnector();
        });
    }
}
