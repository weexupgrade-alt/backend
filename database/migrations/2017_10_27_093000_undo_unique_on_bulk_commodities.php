<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class UndoUniqueOnBulkCommodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_commodities', function(Blueprint $table) {
            $table->dropUnique('bulk_commodities_sku_unique');
            $table->dropUnique('bulk_commodities_barcode_unique');
            $table->unique(['SKU', 'barCode']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_commodities', function() {

        });
    }
}
