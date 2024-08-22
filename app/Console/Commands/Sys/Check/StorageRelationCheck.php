<?php

namespace App\Console\Commands\Sys\Check;

use App\Helper;
use App\Services\Notify\Feishu;
use App\StorageBox;
use App\StorageHistory;
use App\WarehousesPutCommodityBatch;
use App\WarehousesPutStorageBatch;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StorageRelationCheck extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:check-storage-relation-check {--sendType=print}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查储位相关各表的关联关系是否有异常';

    private const TABLE_WAREHOUSE_STORAGES_NAME = 'warehousesStoragesTable';
    private const TABLE_STORAGE_HISTORIES_NAME = 'storageHistoriesTable';
    private const TABLE_STORAGE_BOX_COMMODITIES_NAME = 'storageBoxCommoditiesTable';
    private const TABLE_STORAGE_BOX_NAME = 'storageBoxTable';
    private const TABLE_STORAGE_BATCHES_NAME = 'storageBatchesTable';
    private const TABLE_STORAGE_COMMODITIES_BATCHES_NAME = 'storageCommoditiesBatchesTable';

    private array $tabels = [];

    /**
     * Create a new command instance.
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        $dbLog = Helper::switchReadDatabase(true);
        \Helper::writeLog('storage-relation-check', "switchReadDatabase finished . db_info:" . json_encode($dbLog));

        //表名从模型来获取
        $this->setTables();

        //大宗检查
        $bulkCommodityCheck = $this->checkDataTypeBulkCommodity();
        //小包检查
        $commodityCheck = $this->checkDataTypeCommodity();

        $haveError = [];
        $dateHours = Carbon::now()->format('Y-m-d H:i');
        $notifyText = "【{$dateHours} - 储位关联性数据检查】 \n";
        $allCheck = array_merge($bulkCommodityCheck, $commodityCheck);
        //检查是否有异常
        foreach ($allCheck as $check) {
            //存在异常
            if ($check['error']) {
                $haveError[] = $check;
                $notifyText .= $check['msg'] . "\n";
            }
        }
        if (!empty($haveError)) {
            if ($this->option('sendType') == 'print') {
                echo '[' . Carbon::now()->format('Y-m-d H:i:s') . ']---------------------------' . PHP_EOL;
                print_r($notifyText);
                echo PHP_EOL;
            } else {
                //有异常进行飞书告警
                Feishu::sendNotifyText($notifyText, Feishu::LEVEL_ERROR, [
                    Feishu::TAG_STORAGE
                ]);
            }
        } else {
            if ($this->option('sendType') == 'print') {
                echo '[' . Carbon::now()->format('Y-m-d H:i:s') . ']---------------------------' . PHP_EOL;
                print_r($notifyText);
                echo '正常' . PHP_EOL;
                echo PHP_EOL;
            }
        }
    }

    /**
     * @return array
     */
    private function checkDataTypeBulkCommodity()
    {
        $dataType = 'bulk_commodity';
        $allCheck = [];
        //储位表和储位历史关联是否有异常
        $check = $this->checkHistoryStorage($dataType);
        $allCheck = array_merge($allCheck, $check);

        //非转运检查储位表和储位批次表是否有异常
        $check = $this->checkStorageBoxCommoditiesNoTransport($dataType);
        $allCheck = array_merge($allCheck, $check);
        //转运检查储位表和储位箱子物品表是否有异常
        $check = $this->checkStorageBoxCommoditiesYesTransport($dataType);
        $allCheck = array_merge($allCheck, $check);

        //-- 检查储位表和箱子表关联是否有异常
        $check = $this->checkStorageBox($dataType);
        $allCheck = array_merge($allCheck, $check);

        //检查上架批次和储位箱子物品表关联是否有异常
        $check = $this->checkStorageBoxCommoditiesBatch($dataType);
        $allCheck = array_merge($allCheck, $check);
        return $allCheck;
    }

    /**
     * @return array
     */
    private function checkDataTypeCommodity()
    {
        $dataType = 'commodity';
        $allCheck = [];
        //储位表和储位历史关联是否有异常
        $check = $this->checkHistoryStorage($dataType);
        $allCheck = array_merge($allCheck, $check);

        //非转运检查储位表和储位批次表是否有异常
        $check = $this->checkStorageBoxCommoditiesNoTransport($dataType);
        $allCheck = array_merge($allCheck, $check);

        //-- 检查储位表和箱子表关联是否有异常
        $check = $this->checkStorageBox($dataType);
        $allCheck = array_merge($allCheck, $check);

        //检查上架批次和储位箱子物品表关联是否有异常
        $check = $this->checkStorageBoxCommoditiesBatch($dataType);
        $allCheck = array_merge($allCheck, $check);

        return $allCheck;
    }

    /**
     * 储位表和储位历史关联是否有异常
     * @param string $dataType
     * @return array
     */
    private function checkHistoryStorage(string $dataType = 'bulk_commodity')
    {
        $warehousesStoragesTable = $this->tabels[self::TABLE_WAREHOUSE_STORAGES_NAME];
        $storageHistoriesTable = $this->tabels[self::TABLE_STORAGE_HISTORIES_NAME];

        //储位表和储位历史关联是否有异常
        //大宗小包合并后需要把data_type字段去除
        $sql = "select *
            from {$warehousesStoragesTable} as s
                 left join {$storageHistoriesTable} as b on b.container_id = s.id and b.data_type=s.data_type and b.released_at is null
            where s.data_type = '{$dataType}' and commodity_id is not null
              and b.id is null;";
        $tables = [
            $warehousesStoragesTable,
            $storageHistoriesTable
        ];
        $returnStorage = $this->checkReturn(DB::select($sql), '检查储位表和储位历史表的关联数据', $dataType, $sql, $tables);

        //储位历史表container_id字段对应储位表关联应为一一关联，分组container_id总数正常都是1个
        $sql = "select container_id,count(*) from {$storageHistoriesTable} where data_type='{$dataType}' and released_at is null group by container_id having count(*) != 1;";
        $tables = [
            $storageHistoriesTable
        ];
        $returnContainerStorage = $this->checkReturn(DB::select($sql), '检查储位历史表的container_id字段分组统计数大于1的', $dataType, $sql, $tables);
        return [$returnStorage, $returnContainerStorage];
    }

    /**
     * 非转运检查储位箱子物品表和储位表是否有异常
     * @param string $dataType
     * @return array
     */
    private function checkStorageBoxCommoditiesNoTransport(string $dataType = 'bulk_commodity')
    {
        $warehousesStoragesTable = $this->tabels[self::TABLE_WAREHOUSE_STORAGES_NAME];
        $storageBoxCommoditiesTable = $this->tabels[self::TABLE_STORAGE_BOX_COMMODITIES_NAME];
        //大宗小包合并后需要把data_type字段去除
        $sql = "select *
            from {$storageBoxCommoditiesTable} as sbc
                left join {$warehousesStoragesTable} as s
                    on sbc.warehouse_id = s.warehouse_id  and
                    sbc.container_id = s.container_id::bigint and sbc.storage_area = s.storage_area and
                    sbc.data_type=s.data_type and s.commodity_id is not null
            where sbc.container_id is not null and sbc.commodity_id is not null and sbc.mounted_count > 0 and sbc.data_type = '{$dataType}'
              and sbc.deleted_at is null and s.id is null;";
        $tables = [
            $warehousesStoragesTable,
            $storageBoxCommoditiesTable
        ];
        $return = $this->checkReturn(DB::select($sql), '非转运业务检查储位箱子物品和储位表的关联数据', $dataType, $sql, $tables);

        return [$return];
    }

    /**
     * 转运检查储位表和储位箱子物品表是否有异常
     * @return array
     */
    private function checkStorageBoxCommoditiesYesTransport($dataType = 'bulk_commodity')
    {
        $warehousesStoragesTable = $this->tabels[self::TABLE_WAREHOUSE_STORAGES_NAME];
        $storageBoxCommoditiesTable = $this->tabels[self::TABLE_STORAGE_BOX_COMMODITIES_NAME];
        $storageBoxTable = $this->tabels[self::TABLE_STORAGE_BOX_NAME];
        //转运检查储位表和储位箱子物品表是否有异常
        $sql = "select *
                from {$storageBoxCommoditiesTable} as sbc
                   join {$storageBoxTable} as b on sbc.box_id = b.id and b.deleted_at is null
                   left join {$warehousesStoragesTable} as s on b.container_id = s.id and b.data_type=s.data_type
                where sbc.box_id is not null and sbc.mounted_count > 0 and sbc.data_type = '{$dataType}'
                  and sbc.deleted_at is null and s.id is null;";
        $tables = [
            $storageBoxCommoditiesTable,
            $warehousesStoragesTable
        ];
        $return = $this->checkReturn(DB::select($sql), '转运业务检查储位箱子物品和储位表的关联数据', $dataType, $sql, $tables);
        return [$return];
    }

    /**
     * 检查储位表和箱子表关联是否有异常
     * @return array
     */
    private function checkStorageBox($dataType = 'bulk_commodity')
    {
        $warehousesStoragesTable = $this->tabels[self::TABLE_WAREHOUSE_STORAGES_NAME];
        $storageBoxTable = $this->tabels[self::TABLE_STORAGE_BOX_NAME];
        $storageBoxCommoditiesTable = $this->tabels[self::TABLE_STORAGE_BOX_COMMODITIES_NAME];
        //-- 检查储位表和箱子表关联是否有异常
        //大宗小包合并后需要把data_type字段去除
        $sql = "select *
            from {$warehousesStoragesTable} as s
                 left join {$storageBoxTable} as b on b.container_id = s.id and s.data_type=b.data_type and b.deleted_at is null
            where s.data_type = '{$dataType}'  and commodity_id is not null
              and b.id is null;";
        $tables = [
            $warehousesStoragesTable,
            $storageBoxTable
        ];
        $return = $this->checkReturn(DB::select($sql), '检查储位和储位箱子表的关联数据', $dataType, $sql, $tables);

        //非转运下储位箱子表和储位应为一一关联，分组总数container_id总数正常都是1个
        $sql = "select b.container_id,count(*) from {$storageBoxTable} as b
                 join {$warehousesStoragesTable} as s on b.container_id=s.id and b.data_type=s.data_type and s.release_at is null
                 where b.data_type='{$dataType}' and s.commodity_id > 0 and deleted_at is null and s.is_transport=false group by b.container_id having count(*)!=1";
        $tables = [
            $warehousesStoragesTable,
            $storageBoxTable
        ];
        $returnBox = $this->checkReturn(DB::select($sql), '检查储位箱子非转运下和储位一对一关联数据', $dataType, $sql, $tables);

        //检查储位箱子物品表的box_id字段是否存在NULL，正常box_id字段都是有值
        $sql = "select * from {$storageBoxCommoditiesTable} where data_type='{$dataType}' and mounted_count > 0 and box_id is null and deleted_at is null;";
        $tables = [
            $storageBoxCommoditiesTable,
        ];
        $returnBoxCommodity = $this->checkReturn(DB::select($sql), '检查储位箱子物品表mounted_count > 0 && box_id 是 NULL 数据', $dataType, $sql, $tables);

        return [$return, $returnBox, $returnBoxCommodity];
    }

    /**
     * 检查上架批次和储位箱子物品表关联是否有异常
     * 检查上架批次表父子表关联是否有异常
     * @return array
     */
    private function checkStorageBoxCommoditiesBatch($dataType = 'bulk_commodity')
    {
        $storageBoxCommoditiesTable = $this->tabels[self::TABLE_STORAGE_BOX_COMMODITIES_NAME];
        $storageBatchesTable = $this->tabels[self::TABLE_STORAGE_BATCHES_NAME];
        $storageCommoditiesBatchesTable = $this->tabels[self::TABLE_STORAGE_COMMODITIES_BATCHES_NAME];
        //检查上架批次和储位箱子物品表关联是否有异常
        $sql = "select *
            from {$storageBoxCommoditiesTable} as sbc
                  left join {$storageBatchesTable} as psb
                       on sbc.storage_batch_id = psb.id and sbc.data_type=psb.data_type and psb.deleted_at is null
            where sbc.mounted_count > 0  and sbc.data_type = '{$dataType}'  and sbc.storage_batch_id is not null
              and sbc.deleted_at is null and psb.id is null;";
        $tables = [
            $storageBoxCommoditiesTable,
            $storageBatchesTable
        ];
        $returnBox = $this->checkReturn(DB::select($sql), '检查储位箱子物品和储位上架批次表的关联数据', $dataType, $sql, $tables);

        //检查上架批次表父子表关联是否有异常
        $sql = "select * from {$storageBoxCommoditiesTable} where storage_batch_id in (
            select pcb.parent_batch_id
                from {$storageCommoditiesBatchesTable} as pcb
                     left join {$storageBatchesTable} as psb
                          on pcb.parent_batch_id = psb.id and pcb.data_type=psb.data_type and psb.deleted_at is null
            where pcb.data_type = '{$dataType}' and pcb.deleted_at is null
              and psb.id is null) and mounted_count > 0 and deleted_at is null;";
        $tables = [
            $storageCommoditiesBatchesTable,
            $storageBatchesTable
        ];
        $returnBatch = $this->checkReturn(DB::select($sql), '检查储位上架批次物品表和批次表的关联数据', $dataType, $sql, $tables);
        return [$returnBox, $returnBatch];
    }

    private function setTables()
    {
        if (empty($this->tabels)) {
            $warehousesStoragesTable = (new WarehousesStorage())->getTable();
            $storageHistoriesTable = (new StorageHistory())->getTable();
            $storageBoxCommoditiesTable = (new WarehousesStorageCommodity())->getTable();
            $storageBoxTable = (new StorageBox())->getTable();
            $storageBatchesTable = (new WarehousesPutStorageBatch())->getTable();
            $storageCommoditiesBatchesTable = (new  WarehousesPutCommodityBatch())->getTable();
            $this->tabels = [
                self::TABLE_WAREHOUSE_STORAGES_NAME => $warehousesStoragesTable,
                self::TABLE_STORAGE_HISTORIES_NAME => $storageHistoriesTable,
                self::TABLE_STORAGE_BOX_COMMODITIES_NAME => $storageBoxCommoditiesTable,
                self::TABLE_STORAGE_BOX_NAME => $storageBoxTable,
                self::TABLE_STORAGE_BATCHES_NAME => $storageBatchesTable,
                self::TABLE_STORAGE_COMMODITIES_BATCHES_NAME => $storageCommoditiesBatchesTable,
            ];
        }
        return true;
    }

    private function checkReturn($checkData, $title, $dataType, $sql, $table = []): array
    {
        $error = false;
        $msg = "【dataType={$dataType}】{$title}无异常";
        if (!empty($checkData)) {
            $error = true;
            $msg = "==> {$title}有异常：\n";
            $msg .= "相关数据：" . implode('、', $table) . "\n";
            $msg .= "异常数量：" . count($checkData) . "\n";
            $msg .= "dataType：" . $dataType . "\n";
            $this->error($msg);
        } else {
            $this->info($msg);
        }
        $return = [
            'sql' => $sql,
            'error' => $error,
            'check_data' => $checkData,
            'title' => $title,
            'data_type' => $dataType,
            'msg' => $msg,
            'table' => $table,
        ];
        \Helper::writeLog('storage-relation-check', $return);
        return $return;
    }
}
