<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddNewBarcodeImageUrlToBulkOutboundOrderDeliveryItemNewBarcodes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_delivery_item_new_barcodes', function (Blueprint $table) {
            $table->string('new_barcode_image_url')->nullable()->comment('新条码图片地址');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_order_delivery_item_new_barcodes', function (Blueprint $table) {
            $table->dropColumn('new_barcode_image_url');
        });
    }
}
