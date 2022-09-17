<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class UpdateCommoditiesSkuAndBarCodeIndex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement('DROP INDEX IF EXISTS commodities_sku_index');
        DB::statement('DROP INDEX IF EXISTS commodities_barcode_index');
        DB::statement('CREATE INDEX commodities_sku_index ON commodities  USING gin("SKU" gin_trgm_ops)');
        DB::statement('CREATE INDEX commodities_barcode_index ON commodities  USING gin("barCode" gin_trgm_ops)');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement('DROP INDEX IF EXISTS commodities_sku_index');
        DB::statement('DROP INDEX IF EXISTS commodities_barcode_index');
        DB::statement('CREATE INDEX commodities_sku_index ON commodities  USING btree("SKU")');
        DB::statement('CREATE INDEX commodities_barcode_index ON commodities  USING btree("barCode")');
    }
}
