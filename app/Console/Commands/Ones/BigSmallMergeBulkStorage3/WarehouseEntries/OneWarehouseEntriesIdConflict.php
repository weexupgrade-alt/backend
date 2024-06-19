<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntries;

use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 此脚本对 bulk_warehouse_entries <=10000000 的ID进行处理雪花ID，并保存对应关系来临时关系表里
 * 此脚本为处理大宗头程合并冲突数据处理脚本第一个脚本
 */
class OneWarehouseEntriesIdConflict extends Command
{
    use \Illuminate\Console\ConfirmableTrait;

    protected $signature = 'ones:big-small-merge-three-stage:one-warehouse-entries-id-conflict {--save=0} {--deleteTable=0}';

    protected $description = '处理头程表管理id冲突，写入对应关系对照表';

    public function handle(): void
    {
        // 生产环境时会进行确认询问
        if (!$this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        $deleteTable = (int)$this->option('deleteTable');
        if (1 == $save) {
            $this->info('saveData');
        } else {
            $this->info('dontSaveDate');
        }

        // 删除中间表
        if (1 == $deleteTable) {
            DB::statement('DROP TABLE IF EXISTS tmp_warehouse_entries_intersect_bulk;');
            DB::statement("DROP TABLE IF EXISTS tmp_new_bulk_warehouse_entries;");
            DB::statement("DROP TABLE IF EXISTS tmp_new_warehouse_entries;");
            return ;
        }

        // 克隆大宗头程、小包头程表
        DB::statement("CREATE TABLE tmp_new_bulk_warehouse_entries (LIKE bulk_warehouse_entries INCLUDING ALL);");
        DB::statement("INSERT INTO tmp_new_bulk_warehouse_entries SELECT * FROM bulk_warehouse_entries;");
        DB::statement("CREATE TABLE tmp_new_warehouse_entries (LIKE warehouse_entries INCLUDING ALL);");
        DB::statement("INSERT INTO tmp_new_warehouse_entries SELECT * FROM warehouse_entries;");

        // 创建临时表
        $this->info('开始创建临时表：tmp_warehouse_entries_intersect_bulk');
        DB::statement('
            CREATE TABLE IF NOT EXISTS tmp_warehouse_entries_intersect_bulk (
                id bigint NOT NULL,
                new_id bigint NOT NULL,
                PRIMARY KEY (id)
            );
        ');
        // 雪花 id 唯一
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS unique_new_id ON tmp_warehouse_entries_intersect_bulk (new_id);');
        $this->info('创建临时表成功：tmp_warehouse_entries_intersect_bulk');

        // 所有的表数据都给清了，重新写入
        DB::statement("TRUNCATE TABLE tmp_warehouse_entries_intersect_bulk;");

        $this->info('开始进行数据处理：');
        $idMaps = [];
        // 查询冲突id数量，count(*) = 9144
        $conflictIds = DB::select('select id from bulk_warehouse_entries intersect select id from warehouse_entries');
        // 记录一下冲突数量
        $conflictCount = count($conflictIds);
        $this->line('冲突id数量：' . $conflictCount);
        $bar = $this->output->createProgressBar($conflictCount);
        foreach ($conflictIds as $conflictId) {
            // 具体冲突id 找到后，生成对应雪花id
            $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
            $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
            $idMaps[] = [
                'id' => $conflictId->id,
                'new_id' => $snowflake->id(),
            ];
            $bar->advance();
        }
        $bar->finish();
        echo PHP_EOL;
        $this->info('处理完毕');

        if (1 == $save) {
            $this->line('开始批量插入数据到tmp_warehouse_entries_intersect_bulk临时id映射表');
            DB::table('tmp_warehouse_entries_intersect_bulk')->insert($idMaps);
            $this->info('数据批量插入映射表完毕');
            // 查看映射表数据量是否对照得上
            $count = DB::table('tmp_warehouse_entries_intersect_bulk')->count();
            if ($count != $conflictCount) {
                $this->error('映射表数据 和 冲突数量不一致');
                return;
            }
        }
        $this->info('脚本执行完毕');
    }
}
