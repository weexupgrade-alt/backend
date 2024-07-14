<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntries;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * 此脚本更新大宗头程表id有冲突的用户面板的关联数据
 * 此脚本为处理大宗头程合并冲突数据处理脚本第四个脚本
 * 此佳酿
 */
class FourSqlToUpdateUserPanelInvoices extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:big-small-merge-three-stage:four-sql-to-update-user-panel-invoices';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '处理头程表数据冲突，创建更新用户面板 invoices 表的 sql';


    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        // 从 tmp_warehouse_entries_intersect_bulk 获取需要更新的商品 id
        $needUpdateIds = DB::select(<<<EOF
            SELECT id,new_id from tmp_warehouse_entries_intersect_bulk;
        EOF);

        $valuesStr = '';
        foreach ($needUpdateIds as $key => $needUpdateId) {
            $id = $needUpdateId->id;
            $newId = $needUpdateId->new_id;
            $entry = "('$id', '$newId')";

            if ($key != count($needUpdateIds) - 1) {
                $valuesStr .= $entry . ",";
            } else {
                $valuesStr .= $entry;
            }
        }

        $updateSql = <<<EOF
            UPDATE invoices
            SET identifier = rep.new_id
            FROM (
                VALUES {$valuesStr}
            ) AS rep(id, new_id)
            WHERE invoices.identifier = rep.id
            AND invoices.identifier_type = 'App\BulkWarehouseEntry';
        EOF;

        $updateVerifySql = <<<EOF
            SELECT count(*) as totalcount FROM invoices
            WHERE identifier_type = 'App\BulkWarehouseEntry'
            AND identifier::text IN (
                SELECT id
                FROM (
                    VALUES {$valuesStr}
                ) AS rep(id, new_id)
            );
        EOF;

        $rollbackSql = <<<EOF
            UPDATE invoices
            SET identifier = rep.id
            FROM (
                VALUES {$valuesStr}
            ) AS rep(id, new_id)
            WHERE invoices.identifier = rep.new_id
            AND invoices.identifier_type = 'App\BulkWarehouseEntry';
        EOF;

        $rollbackVerifySql = <<<EOF
            SELECT count(*) as totalcount FROM invoices
            WHERE identifier_type = 'App\BulkWarehouseEntry'
            AND identifier::text IN (
                SELECT new_id
                FROM (
                    VALUES {$valuesStr}
                ) AS rep(id, new_id)
            );
        EOF;

        // Write the update SQL to a file
        $updateFilePath = 'warehouse_entries_update_invoices.sql';
        file_put_contents($updateFilePath, $updateSql);

        // Write the update verify SQL to a file
        $updateVerifyFilePath = 'warehouse_entries_update_verify_invoices.sql';
        file_put_contents($updateVerifyFilePath, $updateVerifySql);

        // Write the rollback SQL to a file
        $rollbackFilePath = 'warehouse_entries_rollback_invoices.sql';
        file_put_contents($rollbackFilePath, $rollbackSql);

        // Write the rollback verify SQL to a file
        $rollbackVerifyFilePath = 'warehouse_entries_rollback_verify_invoices.sql';
        file_put_contents($rollbackVerifyFilePath, $rollbackVerifySql);

        $this->info('更新 sql 写入到 to:' . $updateFilePath);
        $this->info('检查验证 sql 写入到 to:' . $updateVerifyFilePath);
        $this->info('回滚 sql 写入到 to:' . $rollbackFilePath);
        $this->info('回滚 检查验证 sql 写入到 to:' . $rollbackVerifyFilePath);
    }
}
