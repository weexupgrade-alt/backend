<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTypeToDataCachesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('data_caches', function (Blueprint $table) {
            $table->string('type_name', 32)->after('id')->default('');
            $indexBaseName = 'type_name';
            if(!\App\Helper::tableIndexExists(Schema::getConnection(), $table, $indexBaseName)) {
                $table->index($indexBaseName);
            }
        });

        DB::UPDATE("UPDATE data_caches set type_name=? where substring(id, 0, 13)=?", ['batch_orders', 'batch_orders']);

        DB::UPDATE("UPDATE data_caches set type_name=? where substring(id, 0, 11)=?", ['bulk_order', 'bulk_order']);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('data_caches', function (Blueprint $table) {
            $table->dropIndex(['type_name']);
            $table->dropColumn('type_name');
        });
    }
}
