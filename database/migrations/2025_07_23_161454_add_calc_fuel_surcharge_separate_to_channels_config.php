<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCalcFuelSurchargeSeparateToChannelsConfig extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->boolean('calc_fuel_surcharge_separate')->default(false)->comment('是否单独计算燃油附加费');
        });
        // 1.1 初始化 calc_fuel_surcharge_separate 字段
        // ZIPTO_HD_LTL => true
        Db::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update(['calc_fuel_surcharge_separate' => true]);
        // 1.2 添加所有渠道的 enabled_parameters.calc_fuel_surcharge_separate
        DB::statement(
            "
            UPDATE channels_config
            SET enabled_parameters = (
                CASE
                    WHEN NOT (enabled_parameters::jsonb @> '[\"calc_fuel_surcharge_separate\"]'::jsonb) THEN
                        (enabled_parameters::jsonb || jsonb_build_array('calc_fuel_surcharge_separate'))::json
                    ELSE enabled_parameters
                END
            );
        "
        );
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->dropColumn('calc_fuel_surcharge_separate');
        });
    }
}
