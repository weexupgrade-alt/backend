<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

class RenameHybridPickingTableNames extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::rename('outbound_order_jobs', 'hybrid_picking_order_jobs');
        Schema::rename('outbound_order_job_tasks', 'hybrid_picking_order_job_tasks');
        Schema::rename('outbound_order_job_pickings', 'hybrid_picking_order_job_pickings');
        Schema::rename('outbound_order_job_event_logs', 'hybrid_picking_order_job_event_logs');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::rename('hybrid_picking_order_jobs', 'outbound_order_jobs');
        Schema::rename('hybrid_picking_order_job_tasks', 'outbound_order_job_tasks');
        Schema::rename('hybrid_picking_order_job_pickings', 'outbound_order_job_pickings');
        Schema::rename('hybrid_picking_order_job_event_logs', 'outbound_order_job_event_logs');
    }
}
