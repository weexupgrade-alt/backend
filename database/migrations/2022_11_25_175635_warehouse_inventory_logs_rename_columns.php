<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class WarehouseInventoryLogsRenameColumns extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            DB::statement('ALTER TABLE warehouse_inventory_logs RENAME COLUMN "addQuantity" TO add_quantity');
            DB::statement('ALTER TABLE warehouse_inventory_logs RENAME COLUMN "deduceQuantity" TO deduce_quantity');
            DB::statement('ALTER TABLE warehouse_inventory_logs RENAME COLUMN "beforeQuantity" TO before_quantity');
            DB::statement('ALTER TABLE warehouse_inventory_logs RENAME COLUMN "afterQuantity" TO after_quantity');
            DB::statement('ALTER TABLE warehouse_inventory_logs RENAME COLUMN "containerId" TO container_id');
            DB::statement('ALTER TABLE warehouse_inventory_logs RENAME COLUMN "commodityId" TO commodity_id');
            DB::statement('ALTER TABLE warehouse_inventory_logs RENAME COLUMN "changeMethod" TO change_method');
            // $table->renameColumn('addQuantity', 'add_quantity');
            // $table->renameColumn('deduceQuantity', 'deduce_quantity');
            // $table->renameColumn('beforeQuantity', 'before_quantity');
            // $table->renameColumn('afterQuantity', 'after_quantity');
            // $table->renameColumn('containerId', 'container_id');
            // $table->renameColumn('commodityId', 'commodity_id');
            // $table->renameColumn('changeMethod', 'change_method');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_inventory_logs', function (Blueprint $table) {
            $table->renameColumn('deduce_quantity', 'deduceQuantity');
            $table->renameColumn('add_quantity', 'addQuantity');
            $table->renameColumn('before_quantity', 'beforeQuantity');
            $table->renameColumn('after_quantity', 'afterQuantity');
            $table->renameColumn('container_id', 'containerId');
            $table->renameColumn('commodity_id', 'commodityId');
            $table->renameColumn('change_method', 'changeMethod');
        });
    }
}
