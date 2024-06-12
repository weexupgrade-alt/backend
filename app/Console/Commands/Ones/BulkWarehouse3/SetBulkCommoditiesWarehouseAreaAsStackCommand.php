<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\BulkWarehouseStorage;
use App\Helper;
use App\Warehouse;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SetBulkCommoditiesWarehouseAreaAsStackCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulkWarehouse3:set-bulk-commodities-warehouse-area-as-stack {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '设置大宗商品的默认区域为密集区';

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

        $rollback = (int)$this->option('rollback');

        // 回滚
        if ($rollback) {
            // 确保有备份表时才进行回滚
            DB::beginTransaction();
            try {
                $this->handelMsg('开始回滚数据');

                $this->handelMsg('开始回滚商品发货区域表');
                DB::statement("DROP TABLE warehouses_commodities_areas;");
                DB::statement("CREATE TABLE warehouses_commodities_areas (LIKE bak_warehouses_commodities_areas);");
                DB::statement("INSERT INTO warehouses_commodities_areas SELECT * FROM bak_warehouses_commodities_areas;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('回滚数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }

            // 创建物化视图
            $this->handelMsg('回滚完成。');

            return;
        } else {
            // 备份数据表
            DB::beginTransaction();
            try {
                $this->handelMsg('开始备份商品发货区域表');
                DB::statement("DROP TABLE IF EXISTS bak_warehouses_commodities_areas;");
                DB::statement("CREATE TABLE  bak_warehouses_commodities_areas (LIKE warehouses_commodities_areas);");
                DB::statement("INSERT INTO bak_warehouses_commodities_areas SELECT * FROM warehouses_commodities_areas;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('备份数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }
        }

        // 查询设置前商品发货区域表有多少条数据
        $commoditiesAreasCountBefore = DB::selectOne(<<<EOF
            SELECT count(*) as totalcount FROM warehouses_commodities_areas;
        EOF)->totalcount;
        $this->handelMsg('设置前商品发货区域表条数：' . $commoditiesAreasCountBefore);

        // 查询大宗商品数量
        $bulkCommodityCount = DB::selectOne(<<<EOF
            SELECT count(*) as totalcount FROM v2_commodities
            WHERE data_type = 'bulk_commodity'
        EOF)->totalcount;
        $this->handelMsg('大宗商品数量：' . $bulkCommodityCount);

        // 查询仓库列表
        $warehouses = Warehouse::query()->get();
        $this->handelMsg('仓库数量：' . count($warehouses));

        DB::beginTransaction();
        try {
            $progressBar = $this->output->createProgressBar(count($warehouses));
            $progressBar->start();
            foreach ($warehouses as $warehouse) {
                $this->handelMsg('开始为仓库：' . $warehouse->id . ' 设置默认发货区域');
                DB::statement(<<<EOF
                    INSERT INTO warehouses_commodities_areas (warehouse_id, commodity_id, storage_area, created_at, updated_at)
                    SELECT
                    '$warehouse->id',
                    v2c.id,
                    'stack',
                    CURRENT_TIMESTAMP,
                    CURRENT_TIMESTAMP
                    FROM v2_commodities v2c
                    WHERE v2c.data_type = 'bulk_commodity';
                EOF);
                $progressBar->advance();
            }
            $progressBar->finish();

            // 验证大宗商品发货区域数量
            $commoditiesAreasCountAfter = DB::selectOne(<<<EOF
                SELECT count(*) as totalcount FROM warehouses_commodities_areas;
            EOF)->totalcount;
            $this->handelMsg('设置后商品发货区域表条数：' . $commoditiesAreasCountAfter);

            if ($commoditiesAreasCountAfter - $commoditiesAreasCountBefore != $bulkCommodityCount * count($warehouses)) {
                $this->handelMsg('设置的大宗商品发货区域数：' . ($commoditiesAreasCountAfter - $commoditiesAreasCountBefore) . ' 与需要设置的数量：' . $bulkCommodityCount * count($warehouses) . '不一致', 'error');
                return;
            }

            $this->handelMsg('大宗商品默认发货区域设置成功');
            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->handelMsg($th->getMessage(), 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-3-set-bulk-commodities-warehouse-area-as-stack', $msg);
    }

    /**
     * 生成雪花id
     */
    public static function createSnowtId()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        return $snowflake->id();
    }

    public static function getLastBulkContainerId()
    {
        // 查询大宗最大储位编号
        $lastBulkContainer = BulkWarehouseStorage::query()
            ->orderByDesc('container_id')
            ->first();
        $lastBulkContainerId = isset($lastBulkContainer->container_id) ? (int)$lastBulkContainer->container_id + 1 : 100000;
        $lastBulkContainerId = explode('(', (string)$lastBulkContainerId)['0'];

        return $lastBulkContainerId;
    }
}
