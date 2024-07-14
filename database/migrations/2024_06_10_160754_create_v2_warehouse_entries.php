<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateV2WarehouseEntries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_warehouse_entries', function (Blueprint $table) {
            //小包字段
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型:小包/大宗/通用三种类型');
            $table->string('entryId')->unique();
            $table->string('trackingNumber', 10240)->nullable();
            $table->boolean('selfDelivery')->default(true);
            $table->decimal('weight')->default(0);
            $table->string('delivery')->nullable();
            $table->string('state')->nullable();
            $table->string('sender')->nullable();
            $table->text('address')->nullable();
            $table->string('zipCode')->nullable();
            $table->string('contact')->nullable();
            $table->text('remark')->nullable();
            $table->text('questionRemark')->nullable();
            $table->integer('user_id')->unsigned();
            $table->integer('boxes_count')->nullable();
            $table->bigInteger('warehouse_id')->default(1);
            $table->string('commercial_invoice_url')->nullable();
            $table->string('packing_list_url')->nullable();
            $table->string('customs_file_url')->nullable();
            $table->string('entry_type')->nullable();
            $table->boolean('is_official_shipper')->default(false);
            $table->boolean('has_live_unloading_charge')->default(false);
            $table->string('container_standard')->nullable();
            $table->string('currency', 5)->default('USD');
            $table->integer('item_count')->default(0);
            $table->integer('item_mounted_count')->default(0);
            $table->integer('item_real_count')->default(0);

            //大宗字段
            $table->boolean('is_truck')->default(false);
            $table->boolean('is_transport')->default(false);
            $table->integer('count_status')->default(0);
            $table->json('state_table')->nullable();
            $table->integer('arrived_truck_count')->default(0);

            //外键
            $table->foreign('user_id')->references('id')->on('users');

            //时间字段
            $table->timestamps();
            //deleted_at
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('v2_warehouse_entries');
    }
}
