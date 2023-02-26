<?php

use App\Models\OrderLogistics;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class UpdateOrderLogisticsChannelKeyToNewKey extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        OrderLogistics::query()
            ->where('channel_key', 'DHL_EC_Expedited')
            ->update([
                'channel_key' => 'DHL_EC_EXP'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'DHL_EC_Expedited_Max')
            ->update([
                'channel_key' => 'DHL_EC_MAX'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'DHL_EC_Expedited_PLUS')
            ->update([
                'channel_key' => 'DHL_EC_EXP_PLUS'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'UPS_Grd')
            ->update([
                'channel_key' => 'UPS_GRD'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'FedEx')
            ->update([
                'channel_key' => 'FedEx_GRD'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'UPS_2nd')
            ->update([
                'channel_key' => 'UPS_2_DAY_AIR'
            ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        OrderLogistics::query()
            ->where('channel_key', 'DHL_EC_EXP')
            ->update([
                'channel_key' => 'DHL_EC_Expedited'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'DHL_EC_MAX')
            ->update([
                'channel_key' => 'DHL_EC_Expedited_Max'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'DHL_EC_EXP_PLUS')
            ->update([
                'channel_key' => 'DHL_EC_Expedited_PLUS'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'FedEx_GRD')
            ->update([
                'channel_key' => 'FedEx'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'UPS_GRD')
            ->update([
                'channel_key' => 'UPS_Grd'
            ]);

        OrderLogistics::query()
            ->where('channel_key', 'UPS_2_DAY_AIR')
            ->update([
                'channel_key' => 'UPS_2nd'
            ]);
    }
}
