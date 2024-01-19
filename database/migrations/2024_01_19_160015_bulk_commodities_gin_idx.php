<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class BulkCommoditiesGinIdx extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //新建bulk_commodities SKU和barCode的gin索引
        DB::statement('CREATE INDEX bulk_commodities_sku_idx ON bulk_commodities  USING gin("SKU" gin_trgm_ops)');
        DB::statement('CREATE INDEX bulk_commodities_barcode_idx ON bulk_commodities  USING gin("barCode" gin_trgm_ops)');
        //删除原btree索引
        DB::statement('DROP INDEX IF EXISTS bulk_commodities_sku_index');
        DB::statement('DROP INDEX IF EXISTS bulk_commodities_barcode_index');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //删除bulk_commodities SKU和barCode的gin索引
        DB::statement('DROP INDEX IF EXISTS bulk_commodities_sku_idx');
        DB::statement('DROP INDEX IF EXISTS bulk_commodities_barcode_idx');
        //新建原btree索引
        DB::statement('CREATE INDEX bulk_commodities_sku_index ON bulk_commodities  USING btree("SKU")');
        DB::statement('CREATE INDEX bulk_commodities_barcode_index ON bulk_commodities  USING btree("barCode")');
    }
}
