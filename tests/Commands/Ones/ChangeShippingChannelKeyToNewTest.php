<?php
namespace Tests\Commands;

use App\OutboundOrder;
use App\User;
use Exception;
use Tests\TestCase;

class ChangeShippingChannelKeyToNewTest extends TestCase
{

    /**
     * @test
     * @return void
     */
    public function testChangeShippingChannelToNew()
    {
        $res = $this->artisan('ones:change-shipping-channel-key-to-new');

        $res->assertSuccessful();
    }
}
