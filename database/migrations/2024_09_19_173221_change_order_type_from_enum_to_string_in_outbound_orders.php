<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChangeOrderTypeFromEnumToStringInOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("ALTER TABLE outbound_orders DROP CONSTRAINT outbound_orders_order_type_check;");
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('order_type')->nullable()->change();
        });
        DB::statement("ALTER TABLE outbound_orders DROP CONSTRAINT outbound_orders_type_check;");
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('type')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("ALTER TABLE public.outbound_orders ADD CONSTRAINT outbound_orders_order_type_check CHECK (((order_type)::text = ANY ((ARRAY['outbound_order'::character varying, 'direct_order'::character varying])::text[])));");
        DB::statement("ALTER TABLE public.outbound_orders ADD CONSTRAINT outbound_orders_type_check CHECK (((type)::text = ANY ((ARRAY['business'::character varying, 'residential'::character varying])::text[])));");
    }
}
