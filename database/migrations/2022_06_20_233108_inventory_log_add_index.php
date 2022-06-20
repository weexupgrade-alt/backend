<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class InventoryLogAddIndex extends Migration
{
    public function up()
    {
        Schema::table('inventory_logs', function (Blueprint $table) {
            $table->index('commodity_id');
            $table->index('created_at');
            $table->index('updated_at');
        });
    }

    public function down()
    {
        Schema::table('', function (Blueprint $table) {
            $table->dropIndex(['commodity_id','created_at','updated_at']);
        });
    }
}
