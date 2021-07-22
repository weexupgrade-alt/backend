<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ChangeFieldsInModelLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            $table->string('change_method', 30)->nullable(false)->after('meta')->change();
            $table->integer('add_quantity')->nullable(false)->after('change_method')->change();
            $table->integer('deduce_quantity')->nullable(false)->after('add_quantity')->change();
            $table->integer('before_quantity')->nullable(false)->after('deduce_quantity')->change();
            $table->integer('after_quantity')->nullable(false)->after('add_quantity')->change();
            $table->integer('commodity_id')->nullable(false)->after('after_quantity')->change();
            $table->string('commodity_name', 255)->nullable(false)->after('commodity_id')->change();
            $table->string('commodity_barcode', 255)->nullable(false)->after('commodity_name')->change();
            $table->string('container_id', 255)->nullable(false)->after('commodity_barcode')->change();
            $table->string('container', 255)->nullable(false)->after('container_id')->change();
            $table->integer('user_id')->nullable(false)->after('entry_no')->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            $table->string('change_method', 30)->nullable()->after('meta')->change();;
            $table->integer('add_quantity')->nullable()->default(0)->after('change_method')->change();
            $table->integer('deduce_quantity')->nullable()->default(0)->after('add_quantity')->change();
            $table->integer('before_quantity')->nullable()->default(0)->after('deduce_quantity')->change();
            $table->integer('after_quantity')->nullable()->default(0)->after('add_quantity')->change();
            $table->integer('commodity_id')->nullable()->after('after_quantity')->change();
            $table->string('commodity_name', 255)->nullable()->after('commodity_id')->change();;
            $table->string('commodity_barcode', 255)->nullable()->after('commodity_name')->change();;
            $table->integer('container_id')->nullable()->after('commodity_barcode')->change();;
            $table->string('container', 25)->nullable()->after('container_id')->change();;
            $table->integer('user_id')->nullable()->after('entry_no')->change();
        });
    }
}
