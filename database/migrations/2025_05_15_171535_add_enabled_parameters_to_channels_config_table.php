<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class AddEnabledParametersToChannelsConfigTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->json('enabled_parameters')->default(json_encode([]))->after('extra_params');
            $table->string('dimension_limit_unit')->default('cm');
            $table->string('weight_limit_unit')->default('g');
            $table->decimal('service_charge_rate', 10, 2)->default(0);
        });


        // 2. 初始化 enabled_parameters
        $channelsConfig = config('shipping.channel_config.channels');

        foreach ($channelsConfig as $key => $config) {
            DB::table('channels_config')->where('key', $key)->update([
                'enabled_parameters' => json_encode($config['enabled_parameters'] ?? []),
                'dimension_limit_unit' => $config['dimension_limit_unit'] ?? 'cm',
                'weight_limit_unit' => $config['weight_limit_unit'] ?? 'g',
                'service_charge_rate' => $config['service_charge_rate'] ?? 0,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            Schema::table('channels_config', function (Blueprint $table) {
                $table->dropColumn('enabled_parameters');
            });
        });
    }
}
