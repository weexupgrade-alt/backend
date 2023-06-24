<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTruckOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('truck_outbound_orders', function (Blueprint $table) {
            $table->id();
            $table->string('outbound_sn')->index();
            $table->bigInteger('inbound_id')->unsigned();
            $table->enum('state', ['draft','waiting_for_sort','sorted','request_pause','paused','waiting_for_ship','waiting_confirm_custom_pick','rejected_custom_pick','confirmed_custom_pick','finished','uncharged'])->default('draft');
            $table->enum('outbound_type', ['express','truck','hold','other'])->nullable()->comment('快递/卡派/暂存/其他');
            $table->enum('outbound_dest', ['amazon','zipto','private'])->nullable()->comment('配送至 亚马逊/至美通/私人地址');
            $table->string('container_number')->comment('柜号');
            $table->string('shipping_mark')->comment('外箱唛');
            $table->string('shipment_id')->nullable();
            $table->boolean('is_custom')->default(false)->comment('是否自提');
            $table->string('warehouse_code')->nullable()->comment('仓库代码');
            $table->string('amazon_ref')->nullable();
            $table->mediumText('tracking_number')->nullable();
            $table->string('zipto_ref')->nullable();
            $table->integer('count')->unsigned()->comment('件数');
            $table->decimal('volume', 10, 2)->comment('体积');
            $table->decimal('actual_weight', 10, 2)->comment('实重');
            $table->mediumText('remark')->nullable()->comment('备注');
            $table->json('charge_details')->nullable();
            $table->unsignedInteger('user_id')->index();
            $table->foreign('user_id')->references('id')->on('users');
            $table->unsignedBigInteger('warehouse_id')->index();
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->integer('pallet_count')->nullable()->comment('卡板数');
            $table->string('pallet_size')->nullable()->comment('卡板尺寸');
            $table->json('cargo_receipt')->nullable()->comment('签收凭证');
            $table->json('proof_of_delivery')->nullable()->comment('送达凭证');
            $table->timestampTz('plan_fba_time')->nullable()->comment('计划送FBA时间');
            $table->timestampTz('actual_fba_time')->nullable()->comment('实际送FBA时间');
            $table->timestampTz('pallet_time')->nullable()->comment('打托完成时间');
            $table->timestampTz('ready_time')->nullable()->comment('等待发货时间');
            $table->timestampTz('shipping_time')->nullable()->comment('发货时间');
            $table->timestampTz('pickup_time')->nullable()->comment('揽收时间');
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('truck_outbound_orders');
    }
}
