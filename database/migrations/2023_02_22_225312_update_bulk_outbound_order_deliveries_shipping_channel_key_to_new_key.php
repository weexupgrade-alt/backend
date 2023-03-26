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
                'shipping_channel_key' => 'FedEx_GRD'
            ]);

        BulkOutboundOrderDelivery::query()
            ->where('shipping_channel_key', 'ups')
            ->update([
                'shipping_channel_key' => 'UPS_GRD'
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
            ->where('shipping_channel_key', 'FedEx_GRD')
            ->update([
                'shipping_channel_key' => 'fedex'
            ]);

        BulkOutboundOrderDelivery::query()
            ->where('shipping_channel_key', 'UPS_GRD')
            ->update([
                'shipping_channel_key' => 'ups'
            ]);
    }
}
