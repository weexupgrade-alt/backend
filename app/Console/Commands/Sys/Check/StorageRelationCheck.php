<?php

namespace App\Console\Commands\Sys\Check;

use App\Services\Notify\Feishu;
use App\StorageBox;
use App\StorageHistory;
use App\WarehousesPutCommodityBatch;
use App\WarehousesPutStorageBatch;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StorageRelationCheck extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:check-storage-relation-check';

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
        //表名从模型来获取
        $this->setTables();

        //大宗检查
        $bulkCommodityCheck = $this->checkDataTypeBulkCommodity();
        //小包检查
        $commodityCheck = $this->checkDataTypeCommodity();

        $haveError = [];
        $notifyText = "储位关联性数据检查 \n";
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
            //有异常进行飞书告警
            Feishu::sendNotifyText($notifyText, Feishu::LEVEL_ERROR, [
                Feishu::TAG_STORAGE
            ]);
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
        //检查储位历史关联储位是否有异常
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
        //检查储位历史关联储位是否有异常
        $check = $this->checkHistoryStorage($dataType);
        $allCheck = array_merge($allCheck, $check);

        //非转运检查储位表和储位批次表是否有异常
        $check = $this->checkStorageBoxCommoditiesNoTransport($dataType);
        $allCheck = array_merge($allCheck, $check);

        //-- 检查储位表和箱子表关联是否有异常
        $this->checkStorageBox($dataType);
        $allCheck = array_merge($allCheck, $check);

        //检查上架批次和储位箱子物品表关联是否有异常
        $check = $this->checkStorageBoxCommoditiesBatch($dataType);
        $allCheck = array_merge($allCheck, $check);

        return $allCheck;
    }

    /**
     * 检查储位表和储位历史关联是否有异常
     * 检查储位历史关联储位是否有异常
     * @param string $dataType
     * @return array
     */
    private function checkHistoryStorage(string $dataType = 'bulk_commodity')
    {
        $warehousesStoragesTable = $this->tabels[self::TABLE_WAREHOUSE_STORAGES_NAME];
        $storageHistoriesTable = $this->tabels[self::TABLE_STORAGE_HISTORIES_NAME];
        //检查储位表和储位历史关联是否有异常
        $sql = "select *
            from {$storageHistoriesTable} as h
                left join {$warehousesStoragesTable} as s on h.container_id = s.id and s.release_at is null
            where h.data_type = '{$dataType}' and h.released_at is null and s.id is null";
        $returnHis = $this->checkReturn(DB::select($sql), '检查储位历史（' . $storageHistoriesTable . '）和储位（' . $warehousesStoragesTable . '）表的关联数据', $dataType);

        //检查储位历史关联储位是否有异常
        $sql = "select *
            from {$warehousesStoragesTable} as s
                 left join {$storageHistoriesTable} as b on b.container_id = s.id and b.released_at is null
            where s.data_type = '{$dataType}' and commodity_id is not null and s.release_at is null
              and b.id is null;";
        $returnStorage = $this->checkReturn(DB::select($sql), '检查储位表（' . $warehousesStoragesTable . '）和储位历史（' . $storageHistoriesTable . '）表的关联数据', $dataType);
        return [$returnHis, $returnStorage];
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
        $sql = "select *
            from {$storageBoxCommoditiesTable} as sbc
                left join {$warehousesStoragesTable} as s
                    on sbc.warehouse_id = s.warehouse_id and sbc.commodity_id = s.commodity_id and
                    sbc.container_id = s.container_id::bigint and sbc.storage_area = s.storage_area and
                    s.release_at is null
            where s.is_transport = false and sbc.mounted_count > 0 and sbc.data_type = '{$dataType}'
              and sbc.deleted_at is null and s.id is null;";
        $return = $this->checkReturn(DB::select($sql), '检查储位箱子物品（' . $storageBoxCommoditiesTable . '）和储位（' . $warehousesStoragesTable . '）表的关联数据', $dataType);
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
        //转运检查储位表和储位箱子物品表是否有异常
        $sql = "select *
                from {$storageBoxCommoditiesTable} as sbc
                   left join {$warehousesStoragesTable} as s
                         on sbc.warehouse_id = s.warehouse_id and sbc.container_id = s.container_id::bigint and
                         sbc.storage_area = s.storage_area and s.release_at is null
                where s.is_transport = true  and sbc.mounted_count > 0  and sbc.data_type = '{$dataType}'
                  and sbc.deleted_at is null and s.id is null;";
        $return = $this->checkReturn(DB::select($sql), '转运业务检查储位箱子物品（' . $storageBoxCommoditiesTable . '）和储位（' . $warehousesStoragesTable . '）表的关联数据', $dataType);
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
        //-- 检查储位表和箱子表关联是否有异常
        $sql = "select *
            from {$warehousesStoragesTable} as s
                 left join {$storageBoxTable} as b on b.container_id = s.id and b.deleted_at is null
            where s.data_type = '{$dataType}'  and commodity_id is not null  and s.release_at is null
              and b.id is null;";
        $return = $this->checkReturn(DB::select($sql), '检查储位（' . $warehousesStoragesTable . '）和储位箱子（' . $storageBoxTable . '）表的关联数据', $dataType);
        return [$return];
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
                       on sbc.storage_batch_id = psb.id and psb.deleted_at is null
            where sbc.mounted_count > 0  and sbc.data_type = '{$dataType}'  and sbc.storage_batch_id is not null
              and sbc.deleted_at is null and psb.id is null;";
        $returnBox = $this->checkReturn(DB::select($sql), '检查储位箱子物品（' . $storageBoxCommoditiesTable . '）和储位上架批次表（' . $storageBatchesTable . '）的关联数据', $dataType);

        //检查上架批次表父子表关联是否有异常
        $sql = "select *
            from {$storageCommoditiesBatchesTable} as pcb
                     left join {$storageBatchesTable} as psb
                          on pcb.parent_batch_id = psb.id and psb.deleted_at is null
            where pcb.data_type = '{$dataType}' and pcb.deleted_at is null
              and psb.id is null;";
        $returnBatch = $this->checkReturn(DB::select($sql), '检查储位上架批次物品表（' . $storageCommoditiesBatchesTable . '）和批次（' . $storageBatchesTable . '）表的关联数据', $dataType);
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

    private function checkReturn($checkData, $title, $dataType): array
    {
        $error = false;
        $msg = "【dataType={$dataType}】{$title}无异常";
        if (!empty($checkData)) {
            $error = true;
            $msg = "【dataType={$dataType}】{$title}有异常，异常数量：" . count($checkData);
            $this->error($msg);
        } else {
            $this->info($msg);
        }
        $return = [
            'error' => $error,
            'check_data' => $checkData,
            'title' => $title,
            'data_type' => $dataType,
            'msg' => $msg
        ];
        \Helper::writeLog('storage-relation-check', $return);
        return $return;
    }
}
