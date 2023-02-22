<?php

use App\BulkOutboundOrderDelivery;
use Illuminate\Database\Migrations\Migration;

class UpdateBulkOutboundOrderDeliveriesShippingChannelKeyToNewKey extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        BulkOutboundOrderDelivery::query()
            ->where('shipping_channel_key', 'fedex')
            ->update([
                'shipping_channel_key' => 'FedEx_Grd'
            ]);

        BulkOutboundOrderDelivery::query()
            ->where('shipping_channel_key', 'ups')
            ->update([
                'shipping_channel_key' => 'UPS_Grd'
            ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        BulkOutboundOrderDelivery::query()
            ->where('shipping_channel_key', 'FedEx_Grd')
            ->update([
                'shipping_channel_key' => 'fedex'
            ]);

        BulkOutboundOrderDelivery::query()
            ->where('shipping_channel_key', 'UPS_Grd')
            ->update([
                'shipping_channel_key' => 'ups'
            ]);
    }
}
