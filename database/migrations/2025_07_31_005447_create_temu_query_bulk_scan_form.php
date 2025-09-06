<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryBulkScanForm extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_bulk_scan_forms', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('scan_form_sn')->comment('ScanForm单号');
            $table->string('state')->comment('ScanForm状态');
            $table->jsonb('batch_list')->nullable()->comment('ScanForm对应批次列表');
            $table->bigInteger('manifest_id')->nullable()->comment('Manifest ID');
            $table->text('fail_reason')->nullable()->comment('失败原因');
            $table->timestamps();
            $table->softDeletes();
        });
        // 创建索引
        Schema::table('temu_query_bulk_scan_forms', function (Blueprint $table) {
            $table->index('state', 'temu_query_bulk_scan_forms_state_index');
            $table->index('scan_form_sn', 'temu_query_bulk_scan_forms_scan_form_sn_index');
            $table->index('manifest_id', 'temu_query_bulk_scan_forms_manifest_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_query_bulk_scan_forms');
    }
}
