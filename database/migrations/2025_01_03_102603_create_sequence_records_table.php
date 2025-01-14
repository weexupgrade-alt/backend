<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSequenceRecordsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('sequence_records', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('ID');
            $table->string('key')->comment('序列');
            $table->integer('sequence_value')->comment('序列最新值');
            $table->boolean('persistent')->default(false)->comment('持久化，不进行清理');;
            $table->integer('expire_days')->comment('失效天数，0 为不失效');
            $table->timestamps();
            $table->softDeletes();
            $table->unique('key');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('sequence_records');
    }
}
