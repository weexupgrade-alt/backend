<?php

namespace Tests\Commands\Manuals\Sync;

use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatusV2;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SyncOrderLogisicsStatusV2Test extends TestCase
{
    use DatabaseTransactions;

    /**
     * @group test-sync-get-channel-keys
     * @return void
     * @throws \ReflectionException
     */
    public function testGetChannelKeys()
    {
        $targetChannel = [
            "DHL_EC_EXP" => "dhl",
            "DHL_EC_EXP_PLUS" => "dhl",
            "DHL_EC_MAX" => "dhl",
            "FedEx_GRD" => "fedex",
            "FedEx_GRD_LARGE" => "fedex-large",
            "UPS_GRD" => "ups",
            "UPS_2_DAY_AIR" => "ups",
            "E-PAQ-SELECT" => "asendia",
            "E-PAQ-STANDARD" => "asendia",
            "E-PAQ-PLUS" => "asendia",
            'ZIPTO_EXP' => 'osm',
            'ZIPTO_EXP_PLUS' => 'osm',
        ];
        $syncModel = new SyncOrdersLogisticsStatusV2();
        $channels = $this->invokePrivateMethod($syncModel, 'getChannelKeys');
        $this->assertEquals($targetChannel, $channels);
    }
}
