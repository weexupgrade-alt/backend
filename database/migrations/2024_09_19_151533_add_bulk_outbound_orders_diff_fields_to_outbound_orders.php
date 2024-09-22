<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddBulkOutboundOrdersDiffFieldsToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->json('addtion_price_table')->nullable();
            $table->integer('auto_label')->default(0);
            $table->string('bill_third_party_account')->nullable();
            $table->string('bill_third_party_postal_code')->nullable();
            $table->boolean('is_mws')->default(false);
            $table->string('shipment_id')->nullable();
            $table->boolean('is_transport')->default(false);
            $table->timestamp('last_printed_at')->nullable()->comment('最后一次打印时间');
            $table->string('sales_name')->nullable();
            $table->string('sales_order_id')->nullable();
            $table->index('sales_order_id');
            $table->text('sales_order_meta')->nullable();
            $table->string('source')->nullable()->after('type')->comment('订单来源');
            $table->json('state_table')->nullable();
            $table->jsonb('transport_meta')->nullable();
            $table->string('type_backup')->nullable()->after('source')->comment('旧type备份,以后删除');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropColumn([
                'addtion_price_table',
                'auto_label',
                'bill_third_party_account',
                'bill_third_party_postal_code',
                'is_mws',
                'shipment_id',
                'is_transport',
                'last_printed_at',
                'sales_name',
                'sales_order_id',
                'sales_order_meta',
                'source',
                'state_table',
                'transport_meta',
                'type_backup',
            ]);
        });
    }
}
