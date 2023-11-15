<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChangeRobotOrderJobsState extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("
        -- 使用异常处理删除列
            DO $$
            BEGIN
                BEGIN
                    -- 尝试删除列
                    ALTER TABLE robot_order_jobs DROP COLUMN IF EXISTS state;
                EXCEPTION
                    WHEN others THEN
                        -- 捕获异常，什么都不做
                        RAISE NOTICE 'Column does not exist, skipping';
                END;
            END $$;
        ");

        Schema::table('robot_order_jobs', function (Blueprint $table) {
            $table->enum('state', ['CREATED','SENDING','REJECT','ACCEPT','PROCESSING','HOLDING','HOLD','HELD_RELEASING','COMPLETED','FAILED','STATE_CANCELING_FROM_ACCEPT','CANCELING_FROM_HOLD','CANCELING_FROM_PROCESSING','CANCELED','UPDATING'])->comment('任务状态');
        });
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
