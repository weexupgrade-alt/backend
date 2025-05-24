<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMainTicketToSupportTickets extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->boolean('main_ticket')->default(false)->comment('是否主工单');

            // 添加 user_id 和 main_ticket 的复合索引
            $table->index(['user_id', 'main_ticket'], 'idx_support_tickets_user_main_ticket');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropIndex('idx_support_tickets_user_main_ticket');
            $table->dropColumn('main_ticket');
        });
    }
}
