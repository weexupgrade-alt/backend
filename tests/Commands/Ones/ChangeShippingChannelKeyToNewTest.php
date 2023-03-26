<?php
namespace Tests\Commands;

use Tests\TestCase;

class ChangeShippingChannelKeyToNewTest extends TestCase
{
    /**
     * @test
     * @return void
     */
    public function testSuccess()
    {
        $res = $this->artisan('ones:change-shipping-channel-key-to-new');
        $res->assertSuccessful();
    }
}
