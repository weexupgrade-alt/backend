<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ChangeBoxStandardToContainerStandard extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->renameColumn('box_standard', 'container_standard');
        });
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->renameColumn('box_standard', 'container_standard');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->renameColumn('container_standard', 'box_standard');
        });
        Schema::table('bulk_warehouse_entries', function (Blueprint $table) {
            $table->renameColumn('container_standard', 'box_standard');
        });
    }
}
