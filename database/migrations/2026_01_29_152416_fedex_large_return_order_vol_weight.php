<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class FedexLargeReturnOrderVolWeight extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //UPDATE channels_config SET extra_params = '{"return_order_vol_weight_parameter":7500}'::jsonb WHERE key = 'FedEx_GRD_LARGE';
        DB::statement("
            UPDATE channels_config
            SET extra_params = '{\"return_order_vol_weight_parameter\":7500}'::jsonb
            WHERE key = 'FedEx_GRD_LARGE'
        ");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //UPDATE channels_config SET extra_params = '[]'::jsonb WHERE key = 'FedEx_GRD_LARGE';
        DB::statement("
            UPDATE channels_config
            SET extra_params = '[]'::jsonb
            WHERE key = 'FedEx_GRD_LARGE'
        ");
    }
}
