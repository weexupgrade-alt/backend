<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddOsmUrlToManifests extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::rename('dhl_manifests', 'manifests');
        Schema::table('manifests', function(Blueprint $table) {
            $table->string('osm_url')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('manifests', function(Blueprint $table) {
            $table->dropColumn('osm_url');
        });
        Schema::rename('manifests', 'dhl_manifests');
    }
}
