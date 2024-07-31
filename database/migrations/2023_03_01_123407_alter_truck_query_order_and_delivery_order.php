<?php
// phpcs:ignoreFile

use App\Models\TruckDeliveryOrder;
use Illuminate\Support\Facades\DB;
use App\Models\TruckQueryOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AlterTruckQueryOrderAndDeliveryOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // DB::statement('ALTER TABLE truck_query_orders ALTER created_at TYPE timestamp USING created_at AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_query_orders ALTER updated_at TYPE timestamp USING updated_at AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_query_orders ALTER "predictedDeliveryStart" TYPE timestamp USING "predictedDeliveryStart" AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_query_orders ALTER "predictedDeliveryEnd" TYPE timestamp USING "predictedDeliveryEnd" AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_query_orders ALTER "validBefore" TYPE timestamp USING "validBefore" AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER created_at TYPE timestamp USING created_at AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER updated_at TYPE timestamp USING updated_at AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER "arrivedAt" TYPE timestamp USING "arrivedAt" AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER "shipUnloadAt" TYPE timestamp USING "shipUnloadAt" AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER "freeChargeUntil" TYPE timestamp USING "freeChargeUntil" AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER appointed_at TYPE timestamp USING appointed_at AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER loaded_at TYPE timestamp USING loaded_at AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER delivered_at TYPE timestamp USING delivered_at AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER unloaded_at TYPE timestamp USING unloaded_at AT TIME ZONE \'UTC+8\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER returned_at TYPE timestamp USING returned_at AT TIME ZONE \'UTC+8\'');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // DB::statement('ALTER TABLE truck_query_orders ALTER created_at TYPE timestamptz USING created_at AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_query_orders ALTER updated_at TYPE timestamptz USING updated_at AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_query_orders ALTER "predictedDeliveryStart" TYPE timestamptz USING "predictedDeliveryStart" AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_query_orders ALTER "predictedDeliveryEnd" TYPE timestamptz USING "predictedDeliveryEnd" AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_query_orders ALTER "validBefore" TYPE timestamptz USING "validBefore" AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER created_at TYPE timestamptz USING created_at AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER updated_at TYPE timestamptz USING updated_at AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER "arrivedAt" TYPE timestamptz USING "arrivedAt" AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER "shipUnloadAt" TYPE timestamptz USING "shipUnloadAt" AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER "freeChargeUntil" TYPE timestamptz USING "freeChargeUntil" AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER appointed_at TYPE timestamptz USING appointed_at AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER loaded_at TYPE timestamptz USING loaded_at AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER delivered_at TYPE timestamptz USING delivered_at AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER unloaded_at TYPE timestamptz USING unloaded_at AT TIME ZONE \'UTC\'');
        // DB::statement('ALTER TABLE truck_delivery_orders ALTER returned_at TYPE timestamptz USING returned_at AT TIME ZONE \'UTC\'');
    }
}
