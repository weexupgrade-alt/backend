<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CleanStage3SomeTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists("commodities_transfer_logs");
        Schema::dropIfExists("commodities_transfer");
        Schema::dropIfExists("commodity_categories");
        Schema::dropIfExists("warehouse_commodities_transfer");
        Schema::dropIfExists("v1_order_logistics");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
