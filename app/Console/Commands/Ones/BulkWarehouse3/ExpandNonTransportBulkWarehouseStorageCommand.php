<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\Helper;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ExpandNonTransportBulkWarehouseStorageCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulkWarehouse3:expand-non-transport-bulk-warehouse-storage {--rollback=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '展开包含多个SKU的大宗非转运储位';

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

        // 创建物化视图 sql
        $createMatViewSql = <<<EOF
            CREATE MATERIALIZED VIEW IF NOT EXISTS  bulk_storage_commodities_matview AS
            SELECT
                a.data_type,
                m.user_id,
                a.commodity_id,
                m."SKU",
                m."barCode",
                m."declareChineseName",
                a.box_id,
                a.mounted_count,
                b.container_id,
                c.container_id AS container,
                c.type,
                c.source
            FROM
                v2_warehouses_storage_box_commodities AS a
                LEFT JOIN v2_warehouses_storage_boxes AS b ON a.box_id = b.id
                LEFT JOIN v2_warehouses_storages AS c ON b.container_id = c.id
                LEFT JOIN v2_commodities AS m ON a.commodity_id = m.id
            WHERE
                a.data_type = 'bulk_commodity'
                AND a.mounted_count > 0
                AND a.released_at IS NULL
                AND a.deleted_at IS NULL
                AND b.deleted_at IS NULL;
        EOF;

        // 查询包含多个 SKU 的储位
        $queryMuiltSkuContainerSql = <<<EOF
            SELECT
                container_id,
                array_agg(commodity_id) AS commodity_ids,
                sum(mounted_count) AS total_mounted_count,
                array_agg(DISTINCT type) AS distinct_types
            FROM
                bulk_storage_commodities_matview
            WHERE
                type IN ('box', 'truck')
            GROUP BY
                container_id
            HAVING
                count(commodity_id) > 1
            ORDER BY container_id ASC;
        EOF;

        // 回滚
        if ($rollback) {
            // 确保有备份表时才进行回滚
            DB::beginTransaction();
            try {
                $this->handelMsg('开始回滚数据');

                // 删除物化视图
                DB::statement("DROP MATERIALIZED VIEW IF EXISTS bulk_storage_commodities_matview;");

                $this->handelMsg('开始回滚储位表');
                DB::statement("DROP TABLE v2_warehouses_storages;");
                DB::statement("CREATE TABLE v2_warehouses_storages (LIKE bak_v2_warehouse_storages);");
                DB::statement("INSERT INTO v2_warehouses_storages SELECT * FROM bak_v2_warehouse_storages;");

                $this->handelMsg('开始回滚储位箱子表');
                DB::statement("DROP TABLE v2_warehouses_storage_boxes;");
                DB::statement("CREATE TABLE v2_warehouses_storage_boxes (LIKE bak_v2_warehouses_storage_boxes);");
                DB::statement("INSERT INTO v2_warehouses_storage_boxes SELECT * FROM bak_v2_warehouses_storage_boxes;");

                $this->handelMsg('开始回滚储位箱子商品表');
                DB::statement("DROP TABLE v2_warehouses_storage_box_commodities;");
                DB::statement("CREATE TABLE v2_warehouses_storage_box_commodities (LIKE bak_v2_warehouses_storage_box_commodities);");
                DB::statement("INSERT INTO v2_warehouses_storage_box_commodities SELECT * FROM bak_v2_warehouses_storage_box_commodities;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('回滚数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }

            // 创建物化视图
            DB::statement($createMatViewSql);
            $this->handelMsg('回滚完成。');

            return;
        } else {
            // 备份数据表
            DB::beginTransaction();
            try {
                $this->handelMsg('开始备份储位表');
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouse_storages;");
                DB::statement("CREATE TABLE  bak_v2_warehouse_storages (LIKE v2_warehouses_storages);");
                DB::statement("INSERT INTO bak_v2_warehouse_storages SELECT * FROM v2_warehouses_storages;");

                $this->handelMsg('开始备份储位箱子表');
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storage_boxes;");
                DB::statement("CREATE TABLE bak_v2_warehouses_storage_boxes (LIKE v2_warehouses_storage_boxes);");
                DB::statement("INSERT INTO bak_v2_warehouses_storage_boxes SELECT * FROM v2_warehouses_storage_boxes;");

                $this->handelMsg('开始备份储位箱子表商品表');
                DB::statement("DROP TABLE IF EXISTS bak_v2_warehouses_storage_box_commodities;");
                DB::statement("CREATE TABLE bak_v2_warehouses_storage_box_commodities (LIKE v2_warehouses_storage_box_commodities);");
                DB::statement("INSERT INTO bak_v2_warehouses_storage_box_commodities SELECT * FROM v2_warehouses_storage_box_commodities;");

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();
                $this->handelMsg('备份数据出错：' . $th->getMessage(), 'error');
                throw $th;
            }
        }

        // 创建物化视图 bulk_storage_commodities_matview
        $this->handelMsg('开始创建物化视图');

        // 如果不存在则创建
        DB::statement($createMatViewSql);
        $this->handelMsg('物化视图创建成功');

        // 创建映射表
        DB::statement(<<<EOF
            CREATE TABLE IF NOT EXISTS tmp_expanded_container_mapping (
                old_container_id BIGINT,
                new_container_id BIGINT,
                commodity_id BIGINT,
                user_id BIGINT,
                "barCode" VARCHAR(255),
                warehouse_id BIGINT,
                type VARCHAR(50)
            );
        EOF);

        $this->handelMsg('查询储位的 sql：' . $queryMuiltSkuContainerSql);
        $this->handelMsg('开始查询包含多个 SKU 的储位');
        $containers = DB::select($queryMuiltSkuContainerSql);
        $this->handelMsg('处理前符合条件的储位个数：' . count($containers));
        $progressBar = $this->output->createProgressBar(count($containers));
        $progressBar->start();

        // 开始展开储位
        // 统计应该多条映射数据
        $expandedContainerDataMappingCount = 0;
        foreach ($containers as $container) {
            // 去掉字符串两端的大括号
            $commodity_ids_str = trim($container->commodity_ids, '{}');
            // 用逗号分隔字符串并转换为数组
            $container->commodity_ids = preg_split('/,/', $commodity_ids_str);
            $this->handelMsg('开始处理储位：' . json_encode($container));
            $expandedContainerDataMapping = [];
            DB::transaction(function () use ($container, &$expandedContainerDataMapping, &$expandedContainerDataMappingCount) {
                // 查询原储位信息
                /** @var WarehouseStorage $existBulkWarehouseStorage */
                $existBulkWarehouseStorage = WarehouseStorage::query()->find($container->container_id);

                // 查询起始储位编号
                $startContainerId = self::getLastBulkContainerId();
                $this->handelMsg('startContainerId:' . $startContainerId);

                // 遍历箱子
                $boxes = WarehouseStorageBox::query()
                    ->where('container_id', $container->container_id)
                    ->get();

                /** @var WarehouseStorageBox $box */
                foreach ($boxes as $box) {
                    $items = $box->items()
                        ->where('mounted_count', '>', 0)
                        ->whereNull('released_at')
                        ->get();

                    /** @var WarehouseStorageBoxCommodity $item */
                    foreach ($items as $item) {
                        // 生成新储位
                        $newBulkWarehouseStorage = new WarehouseStorage();
                        $newBulkWarehouseStorage->fill($existBulkWarehouseStorage->toArray());
                        // 设置新的雪花id
                        $newBulkWarehouseStorage->id = self::createSnowtId();
                        // 设置新的储位编号
                        $newBulkWarehouseStorage->container_id = $startContainerId;
                        // 设置最大存放容量为当前储位箱子商品的数量
                        $newBulkWarehouseStorage->maxcount = $item->mounted_count;
                        // 设置储位为只支持下架的储位
                        $newBulkWarehouseStorage->allow_type = WarehouseStorage::ALLOW_TYPE_OUTBOUND;
                        $newBulkWarehouseStorage->save();
                        $this->handelMsg('newNumContainerId:' . $newBulkWarehouseStorage->container_id);

                        // 生成新箱子
                        $newBox = new WarehouseStorageBox();
                        $newBox->fill($box->toArray());
                        // 设置新的雪花id
                        $newBox->id = self::createSnowtId();
                        // 设置新的储位id
                        $newBox->container_id = $newBulkWarehouseStorage->id;
                        $newBox->save();

                        // 生成新箱子商品
                        $newBoxItem = new WarehouseStorageBoxCommodity();
                        $newBoxItem->fill($item->toArray());
                        // 设置新的雪花id
                        $newBoxItem->id = self::createSnowtId();
                        // 设置新的箱子id
                        $newBoxItem->box_id = $newBox->id;
                        $newBoxItem->save();

                        // 删除箱子商品
                        $item->delete();

                        // 暂存映射数据
                        $expandedContainerDataMapping[] = [
                            'old_container_id' => $existBulkWarehouseStorage->id,
                            'new_container_id' => $newBulkWarehouseStorage->id,
                            'commodity_id' => $item->commodity_id,
                            'user_id' => $existBulkWarehouseStorage->user_id,
                            'barCode' => $item->commodity->barCode,
                            'warehouse_id' => $existBulkWarehouseStorage->warehouse_id,
                            'type' => $existBulkWarehouseStorage->type,
                        ];
                        $expandedContainerDataMappingCount++;

                        // 储位编号增加1
                        $startContainerId++;
                    }

                    // 删除箱子
                    $box->delete();
                }

                // 检查原储位编号是否生成了对应商品数量的储位箱子商品
                foreach ($container->commodity_ids as $commodity_id) {
                    $existNewStorageBoxItem = WarehouseStorageBoxCommodity::query() /** @phpstan-ignore-line */
                        ->where('commodity_id', $commodity_id)
                        ->whereHas('box.container', function (Builder $query) use ($existBulkWarehouseStorage) {
                            $query->where('letter_container_id', $existBulkWarehouseStorage->letter_container_id)
                                ->where('id', '<>', $existBulkWarehouseStorage->id)
                                ->where('container_id', '<>', $existBulkWarehouseStorage->container_id)
                                ->where('warehouse_id', $existBulkWarehouseStorage->warehouse_id)
                                ->where('user_id', $existBulkWarehouseStorage->user_id)
                                ->where('allow_type', WarehouseStorage::ALLOW_TYPE_OUTBOUND);
                        })
                        ->exists();
                    if ($existNewStorageBoxItem) {
                        $this->handelMsg('储位：' . $container->container_id . ' - 商品：' . $commodity_id . '展开成功');
                    } else {
                        $this->handelMsg('储位：' . $container->container_id . ' - 商品：' . $commodity_id . '展开失败', 'error');
                    }
                }

                // 删除储位
                $existBulkWarehouseStorage->delete();
            });

            // 插入映射数据
            DB::table('tmp_expanded_container_mapping')->insert($expandedContainerDataMapping);

            $progressBar->advance();
            $this->handelMsg('储位：' . $container->container_id . ' - 处理完成');
        }
        $progressBar->finish();

        $realDataMappingCount = DB::table('tmp_expanded_container_mapping')->count();
        if ($expandedContainerDataMappingCount == $realDataMappingCount) {
            $this->handelMsg('预期映射数据数量：' . $expandedContainerDataMappingCount . ' = 实际映射数据数量：' . $realDataMappingCount);
        } else {
            $this->handelMsg('预期映射数据数量：' . $expandedContainerDataMappingCount . ' != 实际映射数据数量：' . $realDataMappingCount, 'error');
        }

        // 更新物化视图
        DB::statement("REFRESH MATERIALIZED VIEW bulk_storage_commodities_matview;");

        // 校验是是否还存在包含多个 SKU 的储位
        $containers = DB::select($queryMuiltSkuContainerSql);
        $afterCount = count($containers);
        $this->handelMsg('处理后符合条件的储位个数：' . $afterCount);

        if ($afterCount > 0) {
            $this->handelMsg('还有 ' . $afterCount . ' 个储位包含多个SKU', 'error');
        } else {
            $this->handelMsg('处理完成，已经不存在包含多个SKU的储位');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-3-expand-non-transport-storage', $msg);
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
        $lastBulkContainer = WarehouseStorage::query()
            ->orderByDesc(DB::raw('container_id::integer'))
            ->first();
        $lastBulkContainerId = isset($lastBulkContainer->container_id) ? (int)$lastBulkContainer->container_id + 1 : 100000;
        $lastBulkContainerId = explode('(', (string)$lastBulkContainerId)['0'];

        return $lastBulkContainerId;
    }
}
