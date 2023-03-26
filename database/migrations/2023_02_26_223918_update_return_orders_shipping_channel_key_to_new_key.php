<?php

use App\ReturnOrder;
use Illuminate\Database\Migrations\Migration;

class UpdateReturnOrdersShippingChannelKeyToNewKey extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        ReturnOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'UPS_Grd')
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
        ReturnOrder::query()
            ->withTrashed()
            ->where('shipping_channel_key', 'UPS_GRD')
            ->update([
                'shipping_channel_key' => 'UPS_Grd'
            ]);
    }
}
