<?php

// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class OptimizationDbIndexChargeSchedulesProblem extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //新增charge_schedules表联合索引schedule_symbol，type，type_id
        //执行时间要需要5分钟左右 ，所以单次只迁移这一条 SQL
        DB::statement("set statement_timeout=0;");
        Schema::table('charge_schedules', function (Blueprint $table) {
            if (!$this->hasIndex('charge_schedules', 'charge_schedules_schedule_symbol_type_type_id_index')) {
                $table->index(['schedule_symbol', 'type', 'type_id'], 'charge_schedules_schedule_symbol_type_type_id_index');
            }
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
        Schema::table('charge_schedules', function (Blueprint $table) {
            if ($this->hasIndex('charge_schedules', 'charge_schedules_schedule_symbol_type_type_id_index')) {
                $table->dropIndex('charge_schedules_schedule_symbol_type_type_id_index');
            }
        });
    }

    /**
     * 检查对应名称的索引是否存在
     * @return bool
     */
    private function hasIndex($tableName, $indexName)
    {
        $sql = "SELECT indexname from pg_indexes where schemaname='public' and tablename='{$tableName}' and indexname='{$indexName}'";
        $check = DB::select($sql);
        return count($check) > 0;
    }
}
