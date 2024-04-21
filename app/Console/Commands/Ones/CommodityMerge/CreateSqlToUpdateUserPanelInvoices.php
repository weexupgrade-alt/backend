<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class CreateSqlToUpdateUserPanelInvoices extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:commodity-merge:create-sql-to-update-user-panel-invoices';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '创建更新用户面板 invoices 表的 sql';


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

        // 从 tmp_commodities_intersect_bulk_commodities 获取需要更新的商品 id
        $needUpdateIds = DB::select(<<<EOF
            SELECT id,new_id from tmp_commodities_intersect_bulk_commodities;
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
            AND invoices.identifier_type = 'App\BulkCommodity';
        EOF;

        $updateVerifySql = <<<EOF
            SELECT count(*) as totalcount FROM invoices
            WHERE identifier_type = 'App\BulkCommodity'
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
            AND invoices.identifier_type = 'App\BulkCommodity';
        EOF;

        $rollbackVerifySql = <<<EOF
            SELECT count(*) as totalcount FROM invoices
            WHERE identifier_type = 'App\BulkCommodity'
            AND identifier::text IN (
                SELECT new_id
                FROM (
                    VALUES {$valuesStr}
                ) AS rep(id, new_id)
            );
        EOF;

        // Write the update SQL to a file
        $updateFilePath = 'update_invoices.sql';
        file_put_contents($updateFilePath, $updateSql);

        // Write the update verify SQL to a file
        $updateVerifyFilePath = 'update_verify_invoices.sql';
        file_put_contents($updateVerifyFilePath, $updateVerifySql);

        // Write the rollback SQL to a file
        $rollbackFilePath = 'rollback_invoices.sql';
        file_put_contents($rollbackFilePath, $rollbackSql);

        // Write the rollback verify SQL to a file
        $rollbackVerifyFilePath = 'rollback_verify_invoices.sql';
        file_put_contents($rollbackVerifyFilePath, $rollbackVerifySql);

        $this->handelMsg('update sql writed to:' . $updateFilePath);
        $this->handelMsg('update verify sql writed to:' . $updateVerifyFilePath);
        $this->handelMsg('rollback sql writed to:' . $rollbackFilePath);
        $this->handelMsg('rollback verify sql writed to:' . $rollbackVerifyFilePath);
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('create-sql-to-update-user-panel-invoices', $msg);
    }
}
