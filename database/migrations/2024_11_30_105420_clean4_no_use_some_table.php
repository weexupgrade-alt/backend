<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Clean4NoUseSomeTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists("commodity_warehouse_old_ids_map");
        Schema::dropIfExists("deleted_baks");
        Schema::dropIfExists("event_logs");
        Schema::dropIfExists("inventory_logs");
        Schema::dropIfExists("model_logs");
        Schema::dropIfExists("warehouses_storage_old_ids_map");
        Schema::dropIfExists("merge_baks");
        Schema::dropIfExists("oauth_access_tokens");
        Schema::dropIfExists("oauth_auth_codes");
        Schema::dropIfExists("oauth_clients");
        Schema::dropIfExists("oauth_personal_access_clients");
        Schema::dropIfExists("oauth_refresh_tokens");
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
