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
            ->withTrashed()
            ->where('shipping_channel_key', 'DHL_EC_Expedited')
            ->update([
                'shipping_channel_key' => 'DHL_EC_EXP'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'DHL_EC_Expedited_Max')
            ->update([
                'shipping_channel_key' => 'DHL_EC_MAX'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'DHL_EC_Expedited_PLUS')
            ->update([
                'shipping_channel_key' => 'DHL_EC_EXP_PLUS'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'UPS_Grd')
            ->update([
                'shipping_channel_key' => 'UPS_GRD'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'FedEx')
            ->update([
                'shipping_channel_key' => 'FedEx_GRD'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'ZIPTO_LTL_DELIVERY')
            ->update([
                'shipping_channel_key' => 'ZIPTO_HD_LTL'
            ]);

        OutboundOrder::query()
            ->withTrashed()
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
            ->withTrashed()
            ->where('shipping_channel_key', 'DHL_EC_EXP')
            ->update([
                'shipping_channel_key' => 'DHL_EC_Expedited'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'DHL_EC_MAX')
            ->update([
                'shipping_channel_key' => 'DHL_EC_Expedited_Max'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'DHL_EC_EXP_PLUS')
            ->update([
                'shipping_channel_key' => 'DHL_EC_Expedited_PLUS'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'FedEx_GRD')
            ->update([
                'shipping_channel_key' => 'FedEx'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'UPS_GRD')
            ->update([
                'shipping_channel_key' => 'UPS_Grd'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'ZIPTO_HD_LTL')
            ->update([
                'shipping_channel_key' => 'ZIPTO_LTL_DELIVERY'
            ]);

        OutboundOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'UPS_2_DAY_AIR')
            ->update([
                'shipping_channel_key' => 'UPS_2nd'
            ]);
    }
}
