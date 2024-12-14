<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ChangeSkusIndexToTemuSkuMaps extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement('DROP INDEX IF EXISTS "temu_sku_maps_skus_index";');
        DB::statement('CREATE INDEX "temu_sku_maps_skus_gin_index" ON "public"."temu_sku_maps" USING gin ("skus" "pg_catalog"."jsonb_ops");');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement('DROP INDEX IF EXISTS "temu_sku_maps_skus_gin_index";');
        Schema::table('temu_sku_maps', function (Blueprint $table) {
            $table->index('skus', 'temu_sku_maps_skus_index');
        });
    }
}
