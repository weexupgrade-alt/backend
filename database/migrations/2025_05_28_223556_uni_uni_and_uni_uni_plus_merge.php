<?php
// phpcs:ignoreFile

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class UniUniAndUniUniPlusMerge extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::table('channels_config')->where('key', 'UNIUNI_PLUS')->delete();
        DB::table('channels_config')->where('key', 'UNIUNI')->update([
            'weight_limit' => '0-13500)',
            'chinese_name' => 'UNIUNI',
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::table('channels_config')->insert([
            'key' => 'UNIUNI_PLUS',
            'name' => 'UNIUNI PLUS',
            'chinese_name' => 'UNIUNI大包',
            'english_name' => 'UNIUNI PLUS',
            'api' => 'uniuni',
            'api_params' => json_encode([]),
            'extra_params' => json_encode([]),
            'weight_limit' => '450-13500)',
            'longest_side' => '0-50)',
            'second_long_side' => null,
            'third_long_side' => null,
            'dimension_limit' => null,
            'vol_weight_parameter' => 7000,
            'price' => null,
            'fule_rate' => null,
            'zone_table' => 'uniuni_zone',
            'price_table' => 'uniuni_plus',
            'remote_extra_table' => null,
            'remote_extra_price' => json_encode([]),
            'use_remote_zone' => false,
            'use_warehouse_zone' => true,
            'outbound_channel' => true,
            'return_channel' => false,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'enabled_parameters' => json_encode([
                "api_params",
                "dimension_equation",
                "dimension_limit",
                "dimension_limit_unit",
                "domestic_channel",
                "label_watermark_params",
                "length_limit",
                "outbound_channel",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "return_channel",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "weight_limit",
                "weight_limit_unit",
                "zone_table",
                "longest_side",
                "volume_equation",
                "volume_limit"
            ])
        ]);
        DB::table('channels_config')->where('key', 'UNIUNI')->update([
            'weight_limit' => '0-450)',
            'chinese_name' => 'UNIUNI小包',
        ]);
    }
}
