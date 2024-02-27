<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexToRules extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('rules', function (Blueprint $table) {
            $table->index('ptype');
            $table->index('v0');
            $table->index('v1');
            $table->index('v2');
            $table->index(['v0', 'v1', 'v2']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('rules', function (Blueprint $table) {
            $table->dropIndex(['ptype']);
            $table->dropIndex(['v0']);
            $table->dropIndex(['v1']);
            $table->dropIndex(['v2']);
            $table->dropIndex(['v0', 'v1', 'v2']);
        });
    }
}
