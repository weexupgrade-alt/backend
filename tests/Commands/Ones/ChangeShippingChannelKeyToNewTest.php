<?php
namespace Tests\Commands;

use Tests\TestCase;

class ChangeShippingChannelKeyToNewTest extends TestCase
{
    /**
     * @test
     * @return void
     */
    public function testOutboundOrderSuccess()
    {
        $res = $this->artisan('ones:change-outbound-order-channel-key');
        $res->assertSuccessful();
    }

    /**
     * @test
     * @return void
     */
    public function testBulkOutboundOrderDeliverySuccess()
    {
        $res = $this->artisan('ones:change-bulk-outbound-order-delivery-channel-key');
        $res->assertSuccessful();
    }

    /**
     * @test
     * @return void
     */
    public function testReturnOrderSuccess()
    {
        $res = $this->artisan('ones:change-return-order-shipping-channel-key');
        $res->assertSuccessful();
    }

    /**
     * @test
     * @return void
     */
    public function testOrderLogisticsSuccess()
    {
        $res = $this->artisan('ones:change-order-logistics-shipping-channel-key');
        $res->assertSuccessful();
    }
}
