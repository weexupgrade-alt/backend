<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AlterContainerIdNumericToBulkStorageHistoryTrackingReturnEntryBox extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        \DB::statement('ALTER TABLE bulk_storage_trackings ALTER COLUMN container_id TYPE INTEGER USING (trim(container_id)::integer);');
        \DB::statement('ALTER TABLE bulk_storage_histories ALTER COLUMN container_id TYPE INTEGER USING (trim(container_id)::integer);');
        \DB::statement('ALTER TABLE return_plan_entry_boxes ALTER COLUMN container_id TYPE INTEGER USING (trim(container_id)::integer);');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
