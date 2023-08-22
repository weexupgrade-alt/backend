<?php

namespace Tests\Commands\Manuals\Sync;

use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatusV2;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionMethod;
use Tests\TestCase;

class SyncOrderLogisicsStatusV2Test extends TestCase
{
    use DatabaseTransactions;

    private $companies = [
        'us_dhl',
        'us_fedex',
        'us_osm',
        'us_ups',
        'us_asendia',
    ];

    /**
     * @group test-sync-get-channel-keys
     * @return void
     * @throws \ReflectionException
     */
    public function testGetChannelKeys()
    {
        $syncModel = new SyncOrdersLogisticsStatusV2();

        $privateMethod = new ReflectionMethod(SyncOrdersLogisticsStatusV2::class, 'getChannelKeys');
        $privateMethod->setAccessible(true);

        $result = $privateMethod->invoke($syncModel);

        $channel_keys = [];
        foreach ($this->companies as $company) {
            $config_file = "channel_" . $company;
            $shipping_config = config("shipping." . $config_file);
            foreach ($shipping_config as $channel => $tmp) {
                $channel_keys[$channel] = $company;
            }
        }
        $this->assertEquals(json_encode($result), json_encode($channel_keys));
    }
}
