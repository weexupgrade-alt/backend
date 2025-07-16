<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddResidentialExtraPriceToChannelsConfig extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->decimal('residential_extra_price', 10, 2)->default(0)->comment('住宅附加费，单位为元');
        });

        // 1.1 初始化 residential_extra_price
        // FedEx_GRD => 2.2
        // FedEx_GRD_LARGE => 0.6
        // UPS_2_DAY_AIR => 2.2
        // UPS_CAD_GRD => 0
        // UPS_GRD => 2.2
        // UPS_Mail_Innovations_Return => 2.2
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update(['residential_extra_price' => 2.2]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update(['residential_extra_price' => 0.6]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update(['residential_extra_price' => 2.2]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update(['residential_extra_price' => 0]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update(['residential_extra_price' => 2.2]);
        DB::table('channels_config')->where('key', 'UPS_Mail_Innovations_Return')->update(['residential_extra_price' => 2.2]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->dropColumn('residential_extra_price');
        });
    }
}
