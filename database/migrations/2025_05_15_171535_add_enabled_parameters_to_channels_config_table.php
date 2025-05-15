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
        });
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
