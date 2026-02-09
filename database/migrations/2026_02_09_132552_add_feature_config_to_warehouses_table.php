<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFeatureConfigToWarehousesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasColumn('warehouses', 'feature_config')) {
            Schema::table('warehouses', function (Blueprint $table) {
                // 默认开启所有功能
                $defaultConfig = json_encode([
                    'inbound_create' => true,
                    'outbound_create' => [
                        'outbound_order' => true,
                        'customer_label' => true,
                        'bill_to_third' => true,
                        'transfer' => true,
                    ],
                    'return_create' => true,
                    'return_warehouse_create' => true,
                ]);
                $table->json('feature_config')->nullable()->default($defaultConfig)->comment('仓库功能配置')->after('currency');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasColumn('warehouses', 'feature_config')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->dropColumn('feature_config');
            });
        }
    }
}
