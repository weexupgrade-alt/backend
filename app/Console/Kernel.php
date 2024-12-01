<?php

namespace App\Console;

use App\Console\Commands\BulkScatterImportCommand;
use App\Console\Commands\Manuals\AddPermissionToRole;
use App\Console\Commands\Manuals\BulkOrderToNotTransport;
use App\Console\Commands\Manuals\CommodityMerge\CheckBuCommodityStateCommand;
use App\Console\Commands\Manuals\CommodityMerge\DeleteDeadLockCommand;
use App\Console\Commands\Manuals\CommodityMerge\RunCommodityPlanCommand;
use App\Console\Commands\Manuals\Caches\RefreshBatchOrderCaches;
use App\Console\Commands\Manuals\Caches\RefreshBulkOutboundOrderCaches;
use App\Console\Commands\Manuals\Charge\CheckChargeResults;
use App\Console\Commands\Manuals\Charge\CompareNoSchedules;
use App\Console\Commands\Manuals\Charge\DeleteLockForSchedulesMaking;
use App\Console\Commands\Manuals\Charge\DeleteUnlockNotifiedKey;
use App\Console\Commands\Manuals\Charge\ForeseeAllChargeables;
use App\Console\Commands\Manuals\Charge\MakeSchedule;
use App\Console\Commands\Manuals\Charge\ScheduleDoCharge;
use App\Console\Commands\Manuals\CommodityScatterImportCommand;
use App\Console\Commands\Manuals\CommodityTransferCommand;
use App\Console\Commands\Manuals\Data\BulkOutboundOrderDeliveryBoxWeightIdentify;
use App\Console\Commands\Manuals\Data\MoveUserCommodityToStackCommand;
use App\Console\Commands\Manuals\Empty\EmptyCommodityStorage;
use App\Console\Commands\Manuals\Empty\RemoveLabelsCommand;
use App\Console\Commands\Manuals\Export\ExportCommodityStorage;
use App\Console\Commands\Manuals\Export\NewExportCommodityStorage;
use App\Console\Commands\Manuals\Import\ImportOSMOrder;
use App\Console\Commands\Manuals\Init\InitWarehouse;
use App\Console\Commands\Manuals\Inventory\ReLockStockOutboundOrder;
use App\Console\Commands\Manuals\Permissions\AddPermissionsToAdminUserNew;
use App\Console\Commands\Manuals\Permissions\AddPermissionsToRoleNew;
use App\Console\Commands\Manuals\Permissions\UpdateRolePermissions;
use App\Console\Commands\Manuals\Sync\SyncEbayOrderByExcel;
use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatusV2;
use App\Console\Commands\Manuals\Temu\RePushErrorRequest;
use App\Console\Commands\Manuals\User\ChangeContactInfo;
use App\Console\Commands\Manuals\User\CreateEmailTokenForNull;
use App\Console\Commands\Manuals\User\EmailForStrongPw;
use App\Console\Commands\Manuals\User\ScanStrongPw;
use App\Console\Commands\Manuals\User\SendVerifyEmail;
use App\Console\Commands\MoveBulkOutboundNewBarcodeToTableCommand;
use App\Console\Commands\Ones\Acl\AddPermissionsToAdminUserMoveReservationsToWarehouseEntry20241031;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNew20240324;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewBulkWarehouse20240719;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\BulkStorage3UpdateOldTableName;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\InventoryLogs\OneMergeInventoryLogsTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\InventoryLogs\TwoUnifyAllInventoryLogsData;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\StorageBatch\OneMergeCommodityBatchTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\StorageBatch\OneMergeStorageBatchTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\StorageHistory\OneMergeStorageHistoryTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntries\FourSqlToUpdateUserPanelInvoices;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntries\OneWarehouseEntriesIdConflict;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntries\ThreeMergeWarehouseEntriesTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntries\TwoWarehouseEntriesRelatedTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxes\OneWarehouseEntryBoxesIdConflict;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxes\ThreeMergeWarehouseEntryBoxesTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxes\TwoWarehouseEntryBoxesRelatedTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxItems\OneWarehouseEntryBoxItemsIdConflict;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxItems\ThreeMergeWarehouseEntryBoxItemsTable;
use App\Console\Commands\Ones\BigSmallMergeBulkStorage3\WarehouseEntryBoxItems\TwoWarehouseEntryBoxItemsRelatedTable;
use App\Console\Commands\Ones\BigSmallMergeTwoStage\AddStorageTray\AddTrayStorage;
use App\Console\Commands\Ones\BigSmallMergeTwoStage\Implement\HandleHistoryInit;
use App\Console\Commands\Ones\BigSmallMergeTwoStage\Implement\HandlePutInit;
use App\Console\Commands\Ones\BigSmallMergeTwoStage\Implement\HandleSmallStorageBoxHistory;
use App\Console\Commands\Ones\BigSmallMergeTwoStage\Temp\TempSeeChargeCount;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNew20240503;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNew2024050302;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewManifests20240711;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewBulkWarehouse30;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewBulkWarehouse301;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewBulkWarehouse302;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewBulkWarehouse303;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewBulkWarehouse304;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewBulkWarehouse305;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewBulkWarehouse306;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewCommodityPreprocess01;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewCommodityPreprocess02;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewCommodityPreprocess03;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewGetBoxPageData20241018;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewGetBoxPageData2024101801;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewMoveReservationsToWarehouseEntry20241031;
use App\Console\Commands\Ones\AlterCommodityNeedMeasure;
use App\Console\Commands\Ones\BulkOutboundChargingToRunChargeCommand;
use App\Console\Commands\Ones\BulkSmallMerge\OutboundOrder\MergeBulkOutboundOrdersToOutboundTable;
use App\Console\Commands\Ones\BulkSmallMerge\PermissionsMerge\MergePermissionInHandleItemsCommand;
use App\Console\Commands\Ones\BulkSmallMerge\WarehouseEntries\WarehouseEntriesBoxItemRealCount;
use App\Console\Commands\Ones\BulkWarehouse3\CompleteMaxcountToBulkStorageCommand;
use App\Console\Commands\Ones\BulkWarehouse3\CompleteWarehouse3FieldsToBulkStorageCommand;
use App\Console\Commands\Ones\BulkWarehouse3\ExpandNonTransportBulkWarehouseStorageCommand;
use App\Console\Commands\Ones\BulkWarehouse3\InitNonTransportBulkWarehouseStorageAllowTypeCommand;
use App\Console\Commands\Ones\BulkWarehouse3\InitOrderBacklog;
use App\Console\Commands\Ones\BulkWarehouse3\InitOrderBacklogCheck;
use App\Console\Commands\Ones\BulkWarehouse3\InitTransportBulkWarehouseStorageCommand;
use App\Console\Commands\Ones\BulkWarehouse3\SetBulkCommoditiesWarehouseAreaAsStackCommand;
use App\Console\Commands\Ones\BulkWarehouse3\SetTakeBatchIdTimeToNonTransportBulkStorageCommand;
use App\Console\Commands\Ones\BulkWarehouse3\UpdateRelationTableAfterExpandBulkWarehouseStorageCommand;
use App\Console\Commands\Ones\ClearDataCommand\ClearBulkCommodityData;
use App\Console\Commands\Ones\ClearDataCommand\UpdateCommodityWarehousesStorageArea;
use App\Console\Commands\Ones\ClearDataCommand\UpdateWarehouseStorageData;
use App\Console\Commands\Ones\CommodityDiscardMerge\CommodityDiscardRecordsAddContainerIdCommand;
use App\Console\Commands\Ones\CommodityDiscardMerge\MergeBulkToCommodityDiscardTable;
use App\Console\Commands\Ones\CommodityMerge\AutoCreateMergePlan;
use App\Console\Commands\Ones\CommodityMerge\BatchHandleCommodityPlan;
use App\Console\Commands\Ones\CommodityMerge\BatchHandleWhiteCommodityPlan;
use App\Console\Commands\Ones\CommodityMerge\CreateConflictIdTempData;
use App\Console\Commands\Ones\CommodityMerge\CreateSqlToUpdateUserPanelInvoices;
use App\Console\Commands\Ones\CommodityMerge\FindOldWarehouseEntryItems;
use App\Console\Commands\Ones\CommodityMerge\FixCommodityAttributeDiffError;
use App\Console\Commands\Ones\CommodityMerge\FixCommodityAttributeDiffError2;
use App\Console\Commands\Ones\CommodityMerge\FixUniqueCommodityStateIsNull;
use App\Console\Commands\Ones\CommodityMerge\LockAllPlan;
use App\Console\Commands\Ones\CommodityMerge\ManualRepairMerge;
use App\Console\Commands\Ones\CommodityMerge\MergeToV2CommoditiesTable;
use App\Console\Commands\Ones\CommodityMerge\UpdateBulkCommodityRelatedTable;
use App\Console\Commands\Ones\CommodityMerge\UpdateDataCachesCommodityIdAfterMerge;
use App\Console\Commands\Ones\CommodityMergeEnd\Check\CheckMergeEndCommodityId;
use App\Console\Commands\Ones\CommodityMergeEnd\HandleCacheDatasTable;
use App\Console\Commands\Ones\CommodityMergeEnd\HandleChangeTypeCancel;
use App\Console\Commands\Ones\CommodityMergeEnd\StorageAreaFixCommand;
use App\Console\Commands\Ones\CommodityMergeEnd\TempFixInventryData;
use App\Console\Commands\Ones\CommodityMergeEnd\UniqueMerge;
use App\Console\Commands\Ones\CommodityMergePreprocess\CompleteUniqueCommodityIdToV2Commodities;
use App\Console\Commands\Ones\CommodityMergePreprocess\ConfirmDraftDeletePlans;
use App\Console\Commands\Ones\CommodityMergePreprocess\DeleteBusinessWhichUserIsDisabledAndExecPlans;
use App\Console\Commands\Ones\CommodityMergePreprocess\DeleteCommoditiesWhichUserIsDisabled;
use App\Console\Commands\Ones\CommodityMergePreprocess\ExecAllWaitingForEndPlansSkipBusinessCheck;
use App\Console\Commands\Ones\CommodityMergePreprocess\InitDiffUserSameBarCodeCommodities;
use App\Console\Commands\Ones\CommodityMergePreprocess\InitDiffUserSameSKUCommodities;
use App\Console\Commands\Ones\CommodityMergePreprocess\InsertUniqueCommodities;
use App\Console\Commands\Ones\CommodityMergePreprocess\PreserveCommoditiesWhichUniqueCommodityIdIsNull;
use App\Console\Commands\Ones\CommodityMergePreprocess\PreserveDeletedCommoditiesWhichUniqueCommodityIdIsNull;
use App\Console\Commands\Ones\CommodityStorageMerge\BulkCommodityDiscardRecordsAddContainerIdCommand;
use App\Console\Commands\Ones\CommodityStorageMerge\BulkWarehouseStorageAddNumberContainerIdCommand;
use App\Console\Commands\Ones\CommodityStorageMerge\BulkWarehouseStorageMapingNumberContainerIdCommand;
use App\Console\Commands\Ones\CommodityStorageMerge\Check\MergeStorageCheck;
use App\Console\Commands\Ones\CommodityStorageMerge\IdConflict\CommodityWarehousesConflict;
use App\Console\Commands\Ones\CommodityStorageMerge\IdConflict\StorageIdConflict;
use App\Console\Commands\Ones\CommodityStorageMerge\Check\StorageIdConflictCheck;
use App\Console\Commands\Ones\CommodityStorageMerge\IdConflict\StorageTypeUpdateIds;
use App\Console\Commands\Ones\CommodityStorageMerge\Merge\MergeStorage;
use App\Console\Commands\Ones\CommodityStorageMerge\UpdateOldTableName;
use App\Console\Commands\Ones\ConvertHostPermissionsToNewType;
use App\Console\Commands\Ones\ConvertHostPermissionsToNewTypeCheck;
use App\Console\Commands\Ones\CreateCommodityForChangeTypeCommand;
use App\Console\Commands\Ones\DeleteWarehouseEntryBefore202306Command;
use App\Console\Commands\Ones\Fixtures\FixOldInventoryLogCommodityId;
use App\Console\Commands\Ones\Fixtures\FixStorageCommodityData;
use App\Console\Commands\Ones\Fixtures\ProcessAliOrdersCharge;
use App\Console\Commands\Ones\Fixtures\TempFixStageData;
use App\Console\Commands\Ones\MoveBulkOutboundOrderToOutboundOrderCommand;
use App\Console\Commands\Ones\RepairOutboundOrderIsPackage;
use App\Console\Commands\Ones\ResetTimestampWithoutTimeZone;
use App\Console\Commands\Ones\Robot\ClassifyWaitingForSortOutboundOrders;
use App\Console\Commands\Ones\Robot\InitRobotToteAndBin;
use App\Console\Commands\Ones\Robot\UpdateIsRobotPickableToOutboundOrders;
use App\Console\Commands\Ones\StatisticRepeatLockStockCommoditiesCommand;
use App\Console\Commands\Ones\Temp\Export\ExportBulkOutboundOrderHandleData;
use App\Console\Commands\Ones\Temp\Export\ExportOutboundOrderHandleData;
use App\Console\Commands\Ones\Temp\Permissions\AddAdminPermissions0229;
use App\Console\Commands\Ones\Temp\Permissions\AddAdminPermissions1222;
use App\Console\Commands\Ones\Temp\TempHandleBulkWarehouseEntryCountData;
use App\Console\Commands\Ones\Temp\TempHandleWarehouseEntryCountData;
use App\Console\Commands\Ones\Temp\UpdateChargeOrdersSubPaymentName;
use App\Console\Commands\Ones\Temp\UpdateChargeOrdersUnpaid;
use App\Console\Commands\Ones\Warehouse3\AddStackStorage1;
use App\Console\Commands\Ones\Warehouse3\CheckContainerBackLog;
use App\Console\Commands\Ones\Fixtures\ExcelImportHump;
use App\Console\Commands\Ones\Incrementer\SyncSequenceToRedisCommand;
use App\Console\Commands\Ones\Robot\UpdateIsRobotPickableToCustomerOutboundOrders;
use App\Console\Commands\Sys\CalculateUserUncharged;
use App\Console\Commands\Sys\Charge\AutoOutboundForUsers;
use App\Console\Commands\Sys\Charge\BulkPutCommodityBatchMakeSchedules;
use App\Console\Commands\Sys\Charge\BulkTransportStorageHistoryMakeSchedules;
use App\Console\Commands\Sys\Charge\CheckChargeOnceModeInvoices;
use App\Console\Commands\Sys\Charge\CheckOnlineChargeOrder;
use App\Console\Commands\Sys\Charge\CheckSchedulesMakingSituation;
use App\Console\Commands\Sys\Charge\CommodityStoragesMakeSchedules;
use App\Console\Commands\Sys\Charge\LockForSchedulesMaking;
use App\Console\Commands\Sys\Charge\ReturnBulkStorageHistoryMakeSchedules;
use App\Console\Commands\Sys\Charge\UnpaidOrderSchedules;
use App\Console\Commands\Sys\Check\CheckContainerSupplyCommand;
use App\Console\Commands\Sys\Check\CheckWeightSizeNegative;
use App\Console\Commands\Sys\Check\CommodityTotalMountedCountCheck;
use App\Console\Commands\Sys\Check\InventoryCheck;
use App\Console\Commands\Sys\Check\InventoryCheck2;
use App\Console\Commands\Sys\Check\InventoryCheck3;
use App\Console\Commands\Sys\Check\InventoryCheck4;
use App\Console\Commands\Sys\Check\PgStatStatementsCheck;
use App\Console\Commands\Sys\Check\StorageRelationCheck;
use App\Console\Commands\Sys\Currency\CheckCurrencyConsistenceCommand;
use App\Console\Commands\Sys\PollAndCheckOrderInventory;
use App\Console\Commands\Sys\PollAndUpdateTasks;
use App\Console\Commands\Sys\Robot\AutoCancelRobotJobs;
use App\Console\Commands\Sys\Robot\CheckTimeoutJobs;
use App\Console\Commands\Sys\Robot\RetryFailedRobotPutawayJobs;
use App\Console\Commands\Sys\Robot\RetryRobotCallback;
use App\Console\Commands\Sys\Robot\AutoCreateRobotPickBatch;
use App\Console\Commands\Sys\Scan\VerifyOssFileUrl;
use App\Console\Commands\Sys\Sync\SyncAliOrdersInfo;
use App\Console\Commands\Sys\Sync\SyncUserState;
use App\Console\Commands\Sys\SystemReconcile;
use App\Console\Commands\Sys\Temu\Check\OrderPushCheck;
use App\Console\Commands\Sys\Temu\Check\OrderStatusCheck;
use App\Console\Commands\Sys\Temu\Statistics\RoughStatistics;
use App\Console\Commands\Sys\TimingTask;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageCommodity;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageOccupyRelease;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageRack;
use App\Services\Charge\Schedule\ScheduleServer;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Console\Commands\Ones\UpdateHostAdminUsertPermissionsIndex;
use App\Console\Commands\Ones\UpdateHostPermissionsIndex;
use App\Console\Commands\Ones\OutboundOrders\UpdateStateForSortedOutboundOders;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [

        // --- sys 系统命令 开始 ---
        TimingTask::class,

        // 异步任务相关
        PollAndUpdateTasks::class,

        // 对账
        SystemReconcile::class,

        // 同步
        SyncUserState::class,
        SyncAliOrdersInfo::class,

        // 检测扫描
        VerifyOssFileUrl::class,

        // 库存相关
        PollAndCheckOrderInventory::class,

        // 扣费相关
        CommodityStoragesMakeSchedules::class,
        BulkPutCommodityBatchMakeSchedules::class,
        BulkTransportStorageHistoryMakeSchedules::class,
        ReturnBulkStorageHistoryMakeSchedules::class,
        LockForSchedulesMaking::class,
        CheckSchedulesMakingSituation::class,
        CalculateUserUncharged::class,
        // --- sys 系统命令 结束 ---

        // --- manual 手动命令 开始 ---
        // 初始化
        InitWarehouse::class,
        InitRobotToteAndBin::class,

        // 同步
        SyncEbayOrderByExcel::class,
        SyncOrdersLogisticsStatusV2::class,

        // 微信

        // 用户相关
        CreateEmailTokenForNull::class,
        SendVerifyEmail::class,
        ChangeContactInfo::class,
        ScanStrongPw::class,
        EmailForStrongPw::class,

        // 导出
        ExportCommodityStorage::class,
        NewExportCommodityStorage::class,

        // 导入
        ImportOSMOrder::class,

        // 缓存相关
        RefreshBulkOutboundOrderCaches::class,
        RefreshBatchOrderCaches::class,

        // 一般扣费相关
        MakeSchedule::class,
        ScheduleDoCharge::class,
        DeleteLockForSchedulesMaking::class,
        DeleteUnlockNotifiedKey::class,
        CompareNoSchedules::class,
        ForeseeAllChargeables::class,
        CheckChargeResults::class,

        //once扣费项流水检查
        CheckChargeOnceModeInvoices::class,
        //检查有重量尺寸的字段
        CheckWeightSizeNegative::class,

        // 库存相关
        ReLockStockOutboundOrder::class,


        // 清空数据
        EmptyCommodityStorage::class,
        RemoveLabelsCommand::class,

        // 修复校正

        // 已上架库存

        // 手动发送请求

        // 检测扫描

        // 其他
        BulkOrderToNotTransport::class,
        AddPermissionToRole::class,

        // 尺寸校正
        BulkOutboundOrderDeliveryBoxWeightIdentify::class, // 大宗出库单箱子重量单位识别
        MoveUserCommodityToStackCommand::class,
        // 更新角色权限
        UpdateRolePermissions::class,
        AddPermissionsToRoleNew::class,
        AddPermissionsToAdminUserNew::class,
        // --- manual 手动命令 结束 ---

        // --- ones 一次性命令 开始 ---
        ConvertHostPermissionsToNewType::class,
        ConvertHostPermissionsToNewTypeCheck::class,
        ExportOutboundOrderHandleData::class,
        ClassifyWaitingForSortOutboundOrders::class,
        ExportBulkOutboundOrderHandleData::class,
        AddAdminPermissions0229::class,
        AddPermissionsToRoleNew20240324::class,
        UpdateHostPermissionsIndex::class,
        UpdateHostAdminUsertPermissionsIndex::class,
        AddPermissionsToRoleNew20240503::class,
        AddPermissionsToRoleNew2024050302::class,
        AddPermissionsToRoleNewManifests20240711::class,

        // 单次执行数据修复
        ProcessAliOrdersCharge::class,
        StatisticRepeatLockStockCommoditiesCommand::class,
        ResetTimestampWithoutTimeZone::class,

        // 产品合并
        CreateConflictIdTempData::class,
        UpdateBulkCommodityRelatedTable::class,
        MergeToV2CommoditiesTable::class,
        UpdateDataCachesCommodityIdAfterMerge::class,
        CreateSqlToUpdateUserPanelInvoices::class,

        // 大宗储位增加数字编号
        BulkWarehouseStorageAddNumberContainerIdCommand::class,
        BulkWarehouseStorageMapingNumberContainerIdCommand::class,
        BulkCommodityDiscardRecordsAddContainerIdCommand::class,

        // 大宗储位3.0历史数据处理
        ExpandNonTransportBulkWarehouseStorageCommand::class,
        UpdateRelationTableAfterExpandBulkWarehouseStorageCommand::class,
        SetBulkCommoditiesWarehouseAreaAsStackCommand::class,
        CompleteWarehouse3FieldsToBulkStorageCommand::class,
        InitTransportBulkWarehouseStorageCommand::class,
        SetTakeBatchIdTimeToNonTransportBulkStorageCommand::class,
        InitNonTransportBulkWarehouseStorageAllowTypeCommand::class,
        CompleteMaxcountToBulkStorageCommand::class,

        // 大宗储位 3.0 添加权限
        AddPermissionsToRoleNewBulkWarehouse30::class,
        AddPermissionsToRoleNewBulkWarehouse301::class,
        AddPermissionsToRoleNewBulkWarehouse302::class,
        AddPermissionsToRoleNewBulkWarehouse303::class,
        AddPermissionsToRoleNewBulkWarehouse304::class,
        AddPermissionsToRoleNewBulkWarehouse305::class,
        AddPermissionsToRoleNewBulkWarehouse306::class,
        AddPermissionsToRoleNewBulkWarehouse20240719::class,
        AddPermissionsToRoleNewCommodityPreprocess01::class,
        AddPermissionsToRoleNewCommodityPreprocess02::class,
        AddPermissionsToRoleNewCommodityPreprocess03::class,

        // 商品合并预处理
        InsertUniqueCommodities::class,
        CompleteUniqueCommodityIdToV2Commodities::class,
        InitDiffUserSameSKUCommodities::class,
        InitDiffUserSameBarCodeCommodities::class,
        DeleteCommoditiesWhichUserIsDisabled::class,
        ConfirmDraftDeletePlans::class,
        DeleteBusinessWhichUserIsDisabledAndExecPlans::class,
        ExecAllWaitingForEndPlansSkipBusinessCheck::class,
        PreserveCommoditiesWhichUniqueCommodityIdIsNull::class,
        PreserveDeletedCommoditiesWhichUniqueCommodityIdIsNull::class,

        // 产品弃置合并
        CommodityDiscardRecordsAddContainerIdCommand::class,
        MergeBulkToCommodityDiscardTable::class,

        // 权限合并
        MergePermissionInHandleItemsCommand::class,

        // 为出库单详情追加 get-box-page-data 路由权限
        AddPermissionsToRoleNewGetBoxPageData20241018::class,

        // 为未扣费订单追加 get-box-page-data 路由权限
        AddPermissionsToRoleNewGetBoxPageData2024101801::class,

        // 更新平台自提出库单是否可机器人拣选字段
        UpdateIsRobotPickableToCustomerOutboundOrders::class,

        // 修改产品表need_measure字段，判断是否为全仓库首次上架
        AlterCommodityNeedMeasure::class,

        // 把「预约入库」权限从「系统工具」移动到「头程单」下面
        AddPermissionsToRoleNewMoveReservationsToWarehouseEntry20241031::class,
        AddPermissionsToAdminUserMoveReservationsToWarehouseEntry20241031::class,

        // --- ones 一次性命令 结束 ---
        CheckCurrencyConsistenceCommand::class, // 定时脚本检验扣费时候的币种和原始订单是否一致
        AddAdminPermissions1222::class,  // 临时处理新增菜单的权限
        TempHandleWarehouseEntryCountData::class, // 临时处理仓库入库单新增字段数据
        TempHandleBulkWarehouseEntryCountData::class, // 临时处理大宗 仓库入库单新增字段数据
        UpdateChargeOrdersUnpaid::class,


        // 库存连续性校验
        InventoryCheck::class,
        InventoryCheck2::class,
        InventoryCheck3::class,
        InventoryCheck4::class,

        // 未扣费订单定期扣费
        UnpaidOrderSchedules::class,

        // 储位3.0初始化脚本
        // 储位3.0 回滚脚本
        // 储位3.0 检测脚本
        CheckContainerBackLog::class,
        CheckWarehouseStorageOccupyRelease::class,
        CheckWarehouseStorageRack::class,
        CheckWarehouseStorageCommodity::class,
        DeleteWarehouseEntryBefore202306Command::class,

        BulkScatterImportCommand::class,
        CommodityScatterImportCommand::class,
        CommodityTransferCommand::class, //产品库内转移批量处理
        // 机器人脚本
        CheckTimeoutJobs::class,
        RetryFailedRobotPutawayJobs::class,
        RetryRobotCallback::class,
        AutoCancelRobotJobs::class,

        PgStatStatementsCheck::class,
        MoveBulkOutboundNewBarcodeToTableCommand::class,

        BulkOutboundChargingToRunChargeCommand::class,
        CommodityTotalMountedCountCheck::class,

        CommodityTotalMountedCountCheck::class,
        // 大宗小包合并脚本 开始
        // 处理id冲突脚本
        StorageIdConflict::class, // 处理储位管理id冲突，写入对应关系对照表
        CommodityWarehousesConflict::class, // 处理库存锁定表id冲突
        StorageTypeUpdateIds::class, // 批量修改储位关联id冲突，主要修改小包储位相关以及库存锁定相关的id冲突
        // 合并数据到新表脚本
        MergeStorage::class, // 合并大小储位表
        UpdateOldTableName::class, // 修改弃用表名，加上 v1 前缀
        // 大宗小包检查脚本
        StorageIdConflictCheck::class,
        MergeStorageCheck::class,

        // 大宗小包合并二阶段脚本
        HandleSmallStorageBoxHistory::class, // 处理小包储位箱子历史数据
        HandlePutInit::class,
        HandleHistoryInit::class,
        AddTrayStorage::class, // 新增卡板区储位
        TempSeeChargeCount::class,
        CreateCommodityForChangeTypeCommand::class,

        //大宗小包合并储位3.0脚本
        //合并头程warehouse-entries表数据脚本
        OneWarehouseEntriesIdConflict::class,
        TwoWarehouseEntriesRelatedTable::class,
        ThreeMergeWarehouseEntriesTable::class,
        FourSqlToUpdateUserPanelInvoices::class,

        //合并头程warehouse_entry_boxes表数据脚本
        OneWarehouseEntryBoxesIdConflict::class,
        TwoWarehouseEntryBoxesRelatedTable::class,
        ThreeMergeWarehouseEntryBoxesTable::class,

        //合并头程warehouse_entry_box_items表数据脚本
        OneWarehouseEntryBoxItemsIdConflict::class,
        TwoWarehouseEntryBoxItemsRelatedTable::class,
        ThreeMergeWarehouseEntryBoxItemsTable::class,

        //合并storage_history表数据脚本
        OneMergeStorageHistoryTable::class,

        //合并warehouses_put_commodity_batch表数据脚本
        OneMergeStorageBatchTable::class,
        //合并warehouses_put_storage_batch表数据脚本
        OneMergeCommodityBatchTable::class,

        //出入库日志合并
        OneMergeInventoryLogsTable::class,
        TwoUnifyAllInventoryLogsData::class,

        //大宗储位3.0修改弃用表名，加上 v1 前缀
        WarehouseEntriesBoxItemRealCount::class,
        InitOrderBacklog::class,
        InitOrderBacklogCheck::class,
        StorageRelationCheck::class,

        // 产品合并脚本
        CheckBuCommodityStateCommand::class, // 辅助查询产品合并当中是否碰到了业务阻碍
        RunCommodityPlanCommand::class,  // 脚本指定某个合并计划开始进行合并
        DeleteDeadLockCommand::class, // 删除可能的原因造成的死锁
        CheckContainerSupplyCommand::class,
        CheckOnlineChargeOrder::class,
        UpdateChargeOrdersSubPaymentName::class,

        FixUniqueCommodityStateIsNull::class, // 修复唯一产品表 state 为null 的情况
        FixCommodityAttributeDiffError::class, // 修复产品表，有唯一产品的字段，但是两者，或者三者属性不同
        FixCommodityAttributeDiffError2::class, // 修复产品表，由于合并导致的字段属性不同
        ExcelImportHump::class, // 修复backend_task表type 驼峰改蛇型

        // 新增小包储位
        AddStackStorage1::class,
        AutoCreateMergePlan::class,

        BatchHandleCommodityPlan::class,
        FindOldWarehouseEntryItems::class,
        BatchHandleWhiteCommodityPlan::class,

        LockAllPlan::class,
        ManualRepairMerge::class,
        SyncSequenceToRedisCommand::class,
        AutoOutboundForUsers::class,
        RepairOutboundOrderIsPackage::class,

        //大宗小包功能模块合并
        WarehouseEntriesBoxItemRealCount::class,

        UniqueMerge::class,  // 产品最终合并脚本
        MoveBulkOutboundOrderToOutboundOrderCommand::class,
        StorageAreaFixCommand::class, // 处理发货区域的问题
        MergeBulkOutboundOrdersToOutboundTable::class,//一次性检查 bulk_outbound_orders表数据合并到outbound_orders表数据和关联数据
        TempFixInventryData::class, // 临时修复灰度出入库日志脏数据，此脚本正式发布之前或者之后就可以删除
        CheckMergeEndCommodityId::class,
        HandleChangeTypeCancel::class, // 关闭所有产品大小转换的任务
        HandleCacheDatasTable::class, // 产品最终合并结束之后，处理data_caches表，将所有数据设置为从新缓存
        TempFixStageData::class, // 修复储位商品数据
        UpdateIsRobotPickableToOutboundOrders::class, // 更新出库单是否可机器人拣选字段
        AutoCreateRobotPickBatch::class, // 自动创建机器人拣选批次x
        // temu检查
        OrderStatusCheck::class, // 检查订单状态
        RePushErrorRequest::class, // 手动重试temu失败推送
        OrderPushCheck::class, // 检查temu订单推送情况

        // 更新等待发货的平台自提订单为已分拣
        UpdateStateForSortedOutboundOders::class,
        OrderPushCheck::class, // 检查temu订单推送情况x
        // temu统计
        RoughStatistics::class, // temu统计每天的订单数量以及注册用户数量
        FixOldInventoryLogCommodityId::class, // 修改出入库日志历史表，老的产品id没有根据产品合并进行替换的问题
        ClearBulkCommodityData::class, // 一些表里面写死的有BulkCommodity，此脚本清楚这些数据，改为Commodity
        UpdateWarehouseStorageData::class,
        UpdateCommodityWarehousesStorageArea::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        //{{{扣费计划 (注意时区！)
        $symbol = Carbon::now()->format('Y-m-d');
        //上大锁
        $scheduleRunTime = ScheduleServer::$separateTimePoint;
        $scheduleRunTime2 = Carbon::parse($scheduleRunTime)->addSeconds(180)->format('H:i');
        $scheduleRunTime3 = Carbon::parse($scheduleRunTime)->addSeconds(360)->format('H:i');

        $scheduleLockTime = Carbon::parse($scheduleRunTime)->subSeconds(60)->format('H:i');
        $scheduleLockDuration = 11460; //比三个小时更多一些
        $scheduleCheckStart = Carbon::parse($scheduleRunTime)->addSeconds(1500)->format('H:i');
        $scheduleCheckEnd = Carbon::parse($scheduleRunTime)->addSeconds(11460)->format('H:i');
        //info('charge_schedule', [$scheduleRunTime2,$scheduleLockTime,$scheduleCheckStart,$scheduleCheckEnd]);

        $schedule->command(LockForSchedulesMaking::class, ['--lockSeconds=' . $scheduleLockDuration, "--lockType='Small'"])->dailyAt($scheduleLockTime)->onOneServer();
        $schedule->command(LockForSchedulesMaking::class, ['--lockSeconds=' . $scheduleLockDuration, "--lockType='Bulk'"])->dailyAt($scheduleLockTime)->onOneServer();

        // 小包储位费
        $schedule->command(CommodityStoragesMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime)->runInBackground()->onOneServer();
        // 大宗按批次扣储位费
        //$schedule->command(BulkPutCommodityBatchMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime2)->runInBackground()->onOneServer();
        // 大宗按日扣储位费
        $schedule->command(BulkTransportStorageHistoryMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime3)->runInBackground()->onOneServer();
        // 大宗按15天扣储位费
        $schedule->command(ReturnBulkStorageHistoryMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime3)->runInBackground()->onOneServer();

        //不断检查计划情况、解锁等。启动的时候应该比扣费计划晚。
        $schedule->command(CheckSchedulesMakingSituation::class, ["--symbol='{$symbol}'"])->everyMinute()->between($scheduleCheckStart, $scheduleCheckEnd)->runInBackground()->onOneServer();
        //}}}

        // 检测每日扣费币种是否前后一致
        $schedule->command(CheckCurrencyConsistenceCommand::class, ["--symbol='{$symbol}'", "--sendType='feiShu'"])->dailyAt('23:50')->runInBackground()->onOneServer();

        // 检测每个单次once扣费名目对应的流水是否存在有多次扣费
        $schedule->command(CheckChargeOnceModeInvoices::class, ["--symbol='{$symbol}'", "--sendType='feiShu'"])->dailyAt('00:10')->runInBackground()->onOneServer();
        // 每天9点10分检测所有充值记录核对状态和金额
        $schedule->command(CheckOnlineChargeOrder::class, ["--symbol='{$symbol}'", "--sendType='feiShu'"])->dailyAt('09:10')->runInBackground()->onOneServer();
        // 第天23点20检查有重量尺寸的字段值存在有无异常
        $schedule->command(CheckWeightSizeNegative::class, ["--symbol='{$symbol}'", "--sendType='feiShu'"])->dailyAt('23:20')->runInBackground()->onOneServer();

        $schedule->command('horizon:snapshot')->everyFiveMinutes();
        $schedule->command(SystemReconcile::class)->dailyAt('00:05');

        // 轮询 锁库存中 的订单
        $schedule->command('sys:poll-and-check-order-inventory')->everyMinute()->runInBackground()->withoutOverlapping(20)->onOneServer();

        // 修复重复锁定库存商品的 sorting_count
        $schedule->command('ones:statistic-repeat-lock-stock-commodities --fix=1')->everyThirtyMinutes()->runInBackground()->withoutOverlapping(20)->onOneServer();

        // 计算用户未扣费的总额 , 跳过每日执行扣费计划的时间段
        $scheduleSkipStart = Carbon::parse($scheduleRunTime)->ceilHour()->subSeconds(360)->format('H:i'); // 16:54
        $scheduleSkipEnd = Carbon::parse($scheduleRunTime)->ceilHour()->addSeconds(3900)->format('H:i'); // 18:05
        $schedule->command(CalculateUserUncharged::class)->hourly()->unlessBetween($scheduleSkipStart, $scheduleSkipEnd);
        // 检查OSS文件地址是否有效
        $ossVerifyTime = Carbon::parse($scheduleRunTime)->ceilHour()->addHours(2)->format('H:i');
        $schedule->command(VerifyOssFileUrl::class)->weeklyOn(1, $ossVerifyTime)->onOneServer();

        // 同步阿里订单信息和物流信息
        $schedule->command(SyncAliOrdersInfo::class)->twiceDaily(1, 13)->appendOutputTo(storage_path("logs/cronSyncAliOrdersInfo.log"));

        // 同步客户状态
        $schedule->command(SyncUserState::class)->everyFourHours()->appendOutputTo(storage_path("logs/cron-sync-user-state.log"));

        // 异步任务轮询更新
        $schedule->command('sys:backend-task-poll-and-update-tasks')->everyFiveMinutes()->withoutOverlapping(30);

        // 未扣费订单定期扣费
        $schedule->command(UnpaidOrderSchedules::class)->dailyAt(UnpaidOrderSchedules::$time)->onOneServer();

        // 未扣费订单定期扣费 北京时间9点执行一次，防止用户面板出账后给用户解禁
        $schedule->command(UnpaidOrderSchedules::class)->dailyAt('09:00')->onOneServer();


        $schedule->command(InventoryCheck::class)->dailyAt('08:10');
        $schedule->command(InventoryCheck2::class)->dailyAt('08:20');
        $schedule->command(InventoryCheck3::class)->dailyAt('08:30');
        $schedule->command(InventoryCheck4::class)->dailyAt('08:40');
        $schedule->command(AutoOutboundForUsers::class)->dailyAt('09:30');

        $schedule->command(CheckContainerBackLog::class)->everyTenMinutes();

        // 储位3.0 的几个检查项
//        $schedule->command('manuals:warehouse3:check-storage-commodity-batch-info --sendType=feiShu')->everyTwoHours();
        $schedule->command('manuals:warehouse3:check-warehouses-storage-occupy-release --sendType=feiShu')->everyTwoHours();
        $schedule->command('sys:check-warehouse-storage-rack')->everyTwoHours();
        $schedule->command('sys:check-warehouse3-storage-commodity')->everyThirtyMinutes();
        //检查储位相关各表的关联关系是否有异常
        $schedule->command('sys:check-storage-relation-check --sendType=feiShu')->everyThreeHours()->unlessBetween($scheduleCheckStart, $scheduleCheckEnd)->runInBackground()->onOneServer();
        // 扣费完成后,机器人自动重试上架任务
        $schedule->command(RetryFailedRobotPutawayJobs::class)->dailyAt($scheduleCheckEnd);
        $schedule->command(CheckTimeoutJobs::class)->dailyAt($scheduleCheckEnd);
        $schedule->command(AutoCancelRobotJobs::class)->hourly();

        //每天使用pg_stat_statements插件统计耗时SQL发出巡查
        $schedule->command(PgStatStatementsCheck::class)->dailyAt('07:10');

        $schedule->command(CommodityTotalMountedCountCheck::class)->everyThirtyMinutes();
        $schedule->command(CheckContainerSupplyCommand::class)->dailyAt("20:20");

        $schedule->command(AutoCreateRobotPickBatch::class)->dailyAt('21:00');
        // temu 定时检查
        $schedule->command(OrderStatusCheck::class)->everyFourHours()->runInBackground();
        $schedule->command(OrderPushCheck::class)->everyFourHours()->runInBackground();
        // temu 统计
        $schedule->command(RoughStatistics::class)->dailyAt('11:00')->runInBackground();
    }

    /**
     * Register the Closure based commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        require base_path('routes/console.php');
    }
}
