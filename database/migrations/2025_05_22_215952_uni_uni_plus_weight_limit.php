<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class UniuniPlusWeightLimit extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::table('channels_config')->where('key', 'UNIUNI_PLUS')->update([
            'weight_limit' => '450-13500)'
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::table('channels_config')->where('key', 'UNIUNI_PLUS')->update([
            'weight_limit' => '0-13500)'
        ]);
    }
}
