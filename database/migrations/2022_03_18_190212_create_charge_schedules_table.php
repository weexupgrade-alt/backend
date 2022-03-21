<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateChargeSchedulesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('charge_schedules', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary();
            $table->string('type', 32);
            $table->bigInteger('type_id')->unsigned();
            $table->string('schedule_symbol', 32);
            $table->smallInteger('status');
            $table->dateTime('plan_run_at');
            $table->dateTime('run_at')->nullable();
            //$table->int('cost_term')->nullable();
            //$table->dateTime('current_period_start')->nullable();
            //$table->dateTime('current_period_end')->nullable();
            $table->decimal('plan_price_sum', 10, 2)->nullable();
            $table->jsonb('price_table');
            //$table->jsonb('charge_items');
            $table->jsonb('supplement')->nullable();
            $table->jsonb('errors')->nullable();
            $table->timestamps();

            $indexList = ['type', 'type_id', 'schedule_symbol', 'plan_run_at', 'run_at'];
            foreach($indexList as $indexBaseName) {
                $table->index($indexBaseName);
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
        Schema::dropIfExists('charge_schedules');
    }
}
