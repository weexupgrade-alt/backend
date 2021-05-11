<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTypeToWarehouseEntries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_entries', function (Blueprint $table) {
            $table->string('commercial_invoice_url')->nullable();
            $table->string('packing_list_url')->nullable();
            $table->string('customs_file_url')->nullable();
            $table->string('entry_type')->nullable();
            $table->boolean('is_official_shipper')->default(false);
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
            $table->dropColumn('commercial_invoice_url');
            $table->dropColumn('packing_list_url');
            $table->dropColumn('customs_file_url');
            $table->dropColumn('entry_type');
            $table->dropColumn('is_official_shipper');
        });
    }
}
