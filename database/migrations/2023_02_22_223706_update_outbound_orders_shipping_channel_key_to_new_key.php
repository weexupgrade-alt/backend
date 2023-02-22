<?php

use App\OutboundOrder;
use Illuminate\Database\Migrations\Migration;

class UpdateOutboundOrdersShippingChannelKeyToNewKey extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        OutboundOrder::query()
            ->where('shipping_channel_key', 'DHL_EC_Expedited')
            ->update([
                'shipping_channel_key' => 'DHL_EC_EXP'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'DHL_EC_Expedited_Max')
            ->update([
                'shipping_channel_key' => 'DHL_EC_MAX'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'DHL_EC_Expedited_PLUS')
            ->update([
                'shipping_channel_key' => 'DHL_EC_EXP_PLUS'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'FedEx')
            ->update([
                'shipping_channel_key' => 'FedEx_Grd'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'ZIPTO_LTL_DELIVERY')
            ->update([
                'shipping_channel_key' => 'ZIPTO_HD_LTL'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'UPS_2nd')
            ->update([
                'shipping_channel_key' => 'UPS_2_DAY_AIR'
            ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        OutboundOrder::query()
            ->where('shipping_channel_key', 'DHL_EC_EXP')
            ->update([
                'shipping_channel_key' => 'DHL_EC_Expedited'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'DHL_EC_MAX')
            ->update([
                'shipping_channel_key' => 'DHL_EC_Expedited_Max'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'DHL_EC_EXP_PLUS')
            ->update([
                'shipping_channel_key' => 'DHL_EC_Expedited_PLUS'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'FedEx_Grd')
            ->update([
                'shipping_channel_key' => 'FedEx'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'ZIPTO_HD_LTL')
            ->update([
                'shipping_channel_key' => 'ZIPTO_LTL_DELIVERY'
            ]);

        OutboundOrder::query()
            ->where('shipping_channel_key', 'UPS_2_DAY_AIR')
            ->update([
                'shipping_channel_key' => 'UPS_2nd'
            ]);
    }
}
