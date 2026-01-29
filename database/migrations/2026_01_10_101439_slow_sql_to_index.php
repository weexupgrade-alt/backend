<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class SlowSqlToIndex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("set statement_timeout=0;");
        //create index message_sku_index on messages ("SKU");
        //create index message_barcode_index on messages ("barcode");
        //create index message_original_barcode_index on messages ("original_barcode");
        //create index message_created_at_index on messages(created_at);
        Schema::table('messages', function (Blueprint $table) {
            $table->index('SKU');
            $table->index('barcode');
            $table->index('original_barcode');
            $table->index('created_at');
        });
        //create index support_tickets_created_at_index on support_tickets (created_at);
        //create index support_tickets_status_index on support_tickets(status);
        //create index support_tickets_ticket_id_index on support_tickets(ticket_id)
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->index('created_at');
            $table->index('status');
            $table->index('ticket_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("set statement_timeout=0;");
        //drop index if exists message_sku_index;
        //drop index if exists message_barcode_index;
        //drop index if exists message_original_barcode_index;
        //drop index if exists message_created_at_index;
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('message_sku_index');
            $table->dropIndex('message_barcode_index');
            $table->dropIndex('message_original_barcode_index');
            $table->dropIndex('message_created_at_index');
        });
        //drop index if exists support_tickets_created_at_index;
        //drop index if exists support_tickets_status_index;
        //drop index if exists support_tickets_ticket_id_index;
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropIndex('support_tickets_created_at_index');
            $table->dropIndex('support_tickets_status_index');
            $table->dropIndex('support_tickets_ticket_id_index');
        });
    }
}
