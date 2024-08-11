<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AlterTruckInboundOrderAndOutboundOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER created_at TYPE timestamp USING created_at AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER updated_at TYPE timestamp USING updated_at AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER plan_shipping_time TYPE timestamp USING plan_shipping_time AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER actual_shipping_time TYPE timestamp USING actual_shipping_time AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER finish_time TYPE timestamp USING finish_time AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER created_at TYPE timestamp USING created_at AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER updated_at TYPE timestamp USING updated_at AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER plan_fba_time TYPE timestamp USING plan_fba_time AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER actual_fba_time TYPE timestamp USING actual_fba_time AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER pallet_time TYPE timestamp USING pallet_time AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER ready_time TYPE timestamp USING ready_time AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER shipping_time TYPE timestamp USING shipping_time AT TIME ZONE 'UTC+8'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER pickup_time TYPE timestamp USING pickup_time AT TIME ZONE 'UTC+8'");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER created_at TYPE timestamptz USING created_at AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER updated_at TYPE timestamptz USING updated_at AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER plan_shipping_time TYPE timestamptz USING plan_shipping_time AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER actual_shipping_time TYPE timestamptz USING actual_shipping_time AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_inbound_orders ALTER finish_time TYPE timestamptz USING finish_time AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER created_at TYPE timestamptz USING created_at AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER updated_at TYPE timestamptz USING updated_at AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER plan_fba_time TYPE timestamptz USING plan_fba_time AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER actual_fba_time TYPE timestamptz USING actual_fba_time AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER pallet_time TYPE timestamptz USING pallet_time AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER ready_time TYPE timestamptz USING ready_time AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER shipping_time TYPE timestamptz USING shipping_time AT TIME ZONE 'UTC'");
        // DB::statement("ALTER TABLE truck_outbound_orders ALTER pickup_time TYPE timestamptz USING pickup_time AT TIME ZONE 'UTC'");
    }
}
