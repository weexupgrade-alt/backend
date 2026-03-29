<?php

namespace App\Console;

use App\Console\Commands\Manuals\Clear\Clearlabel\TimeClearLabelOss;
use App\Console\Commands\Manuals\Clear\ClearOutbound\TimeClearOutboundField;
use App\Console\Commands\Manuals\SfExpress\SfRePushErrorRequest;
use App\Console\Commands\Manuals\Shipping\MonitorShippingPropertyCommand;
use App\Console\Commands\Ones\Acl\AddOrderBoxStoreGetPermissionsToAdminRole20251231;
use App\Console\Commands\Ones\Acl\AddOrderBoxStorePermissionsToAdminRole20251231;
use App\Console\Commands\Ones\Acl\AddPackingMaterialStockPermissions;
use App\Console\Commands\Ones\Release\ClearLabelOss\ClearLabelOss20251112;
use App\Console\Commands\Ones\Release\ClearLabelOss\ResetLabelOss;
use App\Console\Commands\Ones\Release\Shipping\CheckInitShippingMigrate20251005;
use App\Console\Commands\Ones\Release\Shipping\InitShippingRemoteExtraTable;
use App\Console\Commands\Ones\Release\Shipping\InitShippingZoneAndPriceTable;
use App\Console\Commands\ScatterImportCommand;
use App\Console\Commands\Manuals\Caches\RefreshBatchOrderCaches;
use App\Console\Commands\Manuals\Charge\CheckChargeResults;
use App\Console\Commands\Manuals\Charge\CompareChargePackageFromUserPanel;
use App\Console\Commands\Manuals\Charge\CompareNoSchedules;
use App\Console\Commands\Manuals\Charge\DeleteLockForSchedulesMaking;
use App\Console\Commands\Manuals\Charge\DeleteUnlockNotifiedKey;
use App\Console\Commands\Manuals\Charge\ForeseeAllChargeables;
use App\Console\Commands\Manuals\Charge\MakeSchedule;
use App\Console\Commands\Manuals\Charge\ScheduleDoCharge;
use App\Console\Commands\Manuals\CommodityMerge\CheckBuCommodityStateCommand;
use App\Console\Commands\Manuals\CommodityTransferCommand;
use App\Console\Commands\Manuals\Data\ImportFirstLegShipmentBoxes;
use App\Console\Commands\Manuals\Data\MoveUserCommodityToStackCommand;
use App\Console\Commands\Manuals\Empty\EmptyCommodityStorage;
use App\Console\Commands\Manuals\Empty\RemoveLabelsCommand;
use App\Console\Commands\Manuals\Export\ExportCommodityStorage;
use App\Console\Commands\Manuals\Export\NewExportCommodityStorage;
use App\Console\Commands\Manuals\HybridPicking\CancelHybridPickingOrderJobs;
use App\Console\Commands\Manuals\HybridPicking\FinishPickingBatch;
use App\Console\Commands\Manuals\Import\ImportOSMOrder;
use App\Console\Commands\Manuals\Inbound\InboundOrderPutAwayCommand;
use App\Console\Commands\Manuals\Inbound\InboundOrderStockTakeCommand;
use App\Console\Commands\Manuals\Incrementer\RestoreSequenceRecordsCommand;
use App\Console\Commands\Manuals\Init\InitWarehouse;
use App\Console\Commands\Manuals\Init\InitPackingMaterialStocks;
use App\Console\Commands\Manuals\Inventory\ReLockStockOutboundOrder;
use App\Console\Commands\Manuals\Permissions\AddPermissionsToAdminUserNew;
use App\Console\Commands\Manuals\Permissions\AddPermissionsToRoleNew;
use App\Console\Commands\Manuals\Permissions\CheckRoleWarehousePermissionsWhichMissingRule;
use App\Console\Commands\Manuals\Permissions\ExportRoleWarehousePermissions;
use App\Console\Commands\Manuals\Permissions\CopyAllRolesOneWarehousePermissionsToAnotherOne;
use App\Console\Commands\Manuals\Permissions\UpdateRolePermissions;
use App\Console\Commands\Manuals\Sync\SyncEbayOrderByExcel;
use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatusV2;
use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatusV3;
use App\Console\Commands\Manuals\Temu\RePushErrorRequest;
use App\Console\Commands\Manuals\User\ChangeContactInfo;
use App\Console\Commands\Manuals\User\CreateEmailTokenForNull;
use App\Console\Commands\Manuals\User\EmailForStrongPw;
use App\Console\Commands\Manuals\User\ScanStrongPw;
use App\Console\Commands\Manuals\User\SendVerifyEmail;
use App\Console\Commands\Ones\Acl\AddChargeOrdersPermissionsToAdminRole20250831;
use App\Console\Commands\Ones\Acl\AddOfflineChargePermissionsToAdminRole20251103;
use App\Console\Commands\Ones\Acl\AddHybridCompleteTaskPermissionsToAdminRole20250819;
use App\Console\Commands\Ones\Acl\AddHybridStatusPermissionsToAdminRole20260305;
use App\Console\Commands\Ones\Acl\AddInboundBoxPropressPermissionsToAdminRole20250320;
use App\Console\Commands\Ones\Acl\AddAdminRolePermissionWhichMissing;
use App\Console\Commands\Ones\Acl\AddGeometryScanPermissionsToAdminRole20250419;
use App\Console\Commands\Ones\Acl\AddHybridPickingPermissionsToAdminRole20250608;
use App\Console\Commands\Ones\Acl\AddInboundBoxPropressPermissionsToAdminRole20250910;
use App\Console\Commands\Ones\Acl\AddRefreshItemCountPermissionsToAdminRole20250816;
use App\Console\Commands\Ones\Acl\AddInventoryLockDetailsPermissionsToAdminRole20250213;
use App\Console\Commands\Ones\Acl\AddPermissionsToAdminUserMoveReservationsToWarehouseEntry20241031;
use App\Console\Commands\Ones\Acl\AddPermissionsToRoleNewMoveReservationsToWarehouseEntry20241031;
use App\Console\Commands\Ones\Acl\AddReturnOrderDestroyPermissionsToAdminRole20250112;
use App\Console\Commands\Ones\Acl\AddSetWarehouseStorageAllowTypePermissionsToAdminRole20250822;
use App\Console\Commands\Ones\Acl\AddShippingChannelTransformPermissionsToAdminRole20250320;
use App\Console\Commands\Ones\Acl\AddV3ERPListPermissionsToAdminRole20250709;
use App\Console\Commands\Ones\Acl\AddWarehouseStorageTransferLogsRole;
use App\Console\Commands\Ones\Acl\PermissionsAssignmentCheck;
use App\Console\Commands\Ones\Acl\RemoveAdminRolePermissionWhichExcess;
use App\Console\Commands\Ones\Acl\RemoveDepartedPermissionsFromAdminRoleAndAdminUser20250612;
use App\Console\Commands\Ones\Acl\AddHybridPickingResortPermissionsToAdminRole20250923;
use App\Console\Commands\Ones\Acl\AddMoreHybridPickingResortPermissionsToAdminRole20260120;
use App\Console\Commands\Ones\Acl\AddOutboundOrderPrintLabelAndGetTrackingPermissionsToAdminRole20251201;
use App\Console\Commands\Ones\Acl\AddSaveUserPaymentTermsPermissionsToAdminUser20251022;
use App\Console\Commands\Ones\Acl\RemoveSaveUserPaymentTermsPermissionsFromAdminRole20251022;
use App\Console\Commands\Ones\Acl\UpdateUserEmployeePermission20250306;
use App\Console\Commands\Ones\Acl\AddFinancialTransactionsPermissionsToAdminRoleAndUsers20250816;
use App\Console\Commands\Ones\Acl\AddDailyTasksPermissionsToAdminRole20260131;
use App\Console\Commands\Ones\AddOriginTrackingNumberToTemuQueryBulkBatchOrders;
use App\Console\Commands\Ones\AlterCommodityNeedMeasure;
use App\Console\Commands\Ones\BatchUpdateWrongSignatureFeeOrders;
use App\Console\Commands\Ones\BigSmallMergeTwoStage\AddStorageTray\AddTrayStorage;
use App\Console\Commands\Ones\ClearDataCommand\ClearBulkCommodityData;
use App\Console\Commands\Ones\ClearDataCommand\UpdateCommodityWarehousesStorageArea;
use App\Console\Commands\Ones\ClearDataCommand\UpdateWarehouseStorageData;
use App\Console\Commands\Ones\Commodity\MigrateCommodityToCommodity;
use App\Console\Commands\Ones\Commodity\UpdateUserCommodityBarcodeAndSku;
use App\Console\Commands\Ones\Fixtures\FixOldInventoryLogCommodityId;
use App\Console\Commands\Ones\HybridPicking\EnableHybridPickingForWarehouse;
use App\Console\Commands\Ones\Incrementer\SyncCacheSequenceToRedisAndTableCommand;
use App\Console\Commands\Ones\Incrementer\SyncSequenceToRedisAndTableCommand;
use App\Console\Commands\Ones\Release\InboundOrder\HandleInboundBoxState;
use App\Console\Commands\Ones\Release\Acl\InitWarehouseCommodityAndUserRelation;
use App\Console\Commands\Ones\Release\InboundOrder\AddLoadTypeToInboundOrder20250214;
use App\Console\Commands\Ones\Release\InboundOrder\HandleInboundBoxTrackingAt;
use App\Console\Commands\Ones\Release\Message\HandleMessageNamespaceHistoryData;
use App\Console\Commands\Ones\Release\Message\HandleMessageOrderOnHistoryData;
use App\Console\Commands\Ones\Release\OutboundOrderPickngBatch\InitPickingBatchLayer;
use App\Console\Commands\Ones\Release\Storage\SetWarehouseStorageLayer;
use App\Console\Commands\Ones\Release\SupportTickets\AddMainTicketToSupportTickets20250512;
use App\Console\Commands\Ones\RepairOutboundOrderERPOrderId;
use App\Console\Commands\Ones\ReprintOutboundOrderWatermark;
use App\Console\Commands\Ones\ResetTimestampWithoutTimeZone;
use App\Console\Commands\Ones\Robot\InitRobotToteAndBin;
use App\Console\Commands\Ones\StatisticRepeatLockStockCommoditiesCommand;
use App\Console\Commands\Ones\ReleaseEmptyStorage;
use App\Console\Commands\Ones\Temp\OpenAllUserSupportTicketsCommand;
use App\Console\Commands\Ones\Temp\AddCreatorForOnlineChargeOrdersCommand;
use App\Console\Commands\Ones\TranslateDataAbsolutePathToRelativePath;
use App\Console\Commands\Ones\UniUniAndUniUniPlusMerge;
use App\Console\Commands\Manuals\OneOff\UpdateWarehouseFeatures;
use App\Console\Commands\Ones\Warehouse3\AddStackStorage1;
use App\Console\Commands\Ones\Warehouse3\CheckContainerBackLog;
use App\Console\Commands\Ones\ConvertLangToJson;
use App\Console\Commands\Ones\Release\SupportTickets\ChangeSupportTicketsCategoryFromNameToKey20250614;
use App\Console\Commands\Ones\AddPrefixToRedisKey;
use App\Console\Commands\SfExpress\SfInboundOrderRepush;
use App\Console\Commands\Sys\AsyncTask\BackendTaskImportDel;
use App\Console\Commands\Sys\AsyncTask\KillQueueTask;
use App\Console\Commands\Sys\AsyncTask\QueueMonitorCommand;
use App\Console\Commands\Sys\CalculateUserUncharged;
use App\Console\Commands\Sys\Charge\AutoOutboundEveryday;
use App\Console\Commands\Sys\Charge\AutoOutboundForUsers;
use App\Console\Commands\Sys\Charge\TransportStorageHistoryMakeSchedules;
use App\Console\Commands\Sys\Charge\CheckChargeOnceModeInvoices;
use App\Console\Commands\Sys\Charge\CheckOnlineChargeOrder;
use App\Console\Commands\Sys\Charge\CheckSchedulesMakingSituation;
use App\Console\Commands\Sys\Charge\CommodityStoragesMakeSchedules;
use App\Console\Commands\Sys\Charge\LockForSchedulesMaking;
use App\Console\Commands\Sys\Charge\ReturnStorageHistoryMakeSchedules;
use App\Console\Commands\Sys\Charge\UnpaidOrderSchedules;
use App\Console\Commands\Sys\Check\AliyunLogCheck;
use App\Console\Commands\Sys\Check\CheckUsersERPNames;
use App\Console\Commands\Sys\Check\CheckWeightSizeNegative;
use App\Console\Commands\Sys\Check\CommodityTotalMountedCountCheck;
use App\Console\Commands\Sys\Check\InventoryCheck;
use App\Console\Commands\Sys\Check\InventoryCheck2;
use App\Console\Commands\Sys\Check\InventoryCheck3;
use App\Console\Commands\Sys\Check\InventoryCheck4;
use App\Console\Commands\Sys\Check\PgStatStatementsCheck;
use App\Console\Commands\Sys\Check\QueueMonitorHandling;
use App\Console\Commands\Sys\Check\StorageRelationCheck;
use App\Console\Commands\Sys\Currency\CheckCurrencyConsistenceCommand;
use App\Console\Commands\Sys\PollAndCheckOrderInventory;
use App\Console\Commands\Sys\PollAndEarlyWarningTasks;
use App\Console\Commands\Sys\PollAndUpdateTasks;
use App\Console\Commands\Sys\PollTasksConcurrentLockCleanup;
use App\Console\Commands\Sys\Robot\AutoCancelRobotJobs;
use App\Console\Commands\Sys\Robot\AutoCreateRobotPickBatch;
use App\Console\Commands\Sys\Robot\CheckTimeoutJobs;
use App\Console\Commands\Sys\Robot\RetryFailedRobotPutawayJobs;
use App\Console\Commands\Sys\Robot\RetryRobotCallback;
use App\Console\Commands\Sys\Robot\RobotOrderJobsTimeout;
use App\Console\Commands\Sys\Scan\VerifyOssFileUrl;
use App\Console\Commands\Sys\SequenceSyncCheckCommand;
use App\Console\Commands\Sys\SfExpress\Check\CustomerLabelOrderPushCheck;
use App\Console\Commands\Sys\SfExpress\Check\CustomerLabelOrderStatusCheck;
use App\Console\Commands\Sys\SfExpress\Check\InboundOrderPushCheck;
use App\Console\Commands\Sys\SfExpress\Check\InboundOrderStatusCheck;
use App\Console\Commands\Sys\SfExpress\Check\TransferOrderPushCheck;
use App\Console\Commands\Sys\SfExpress\Check\TransferOrderStatusCheck;
use App\Console\Commands\Sys\SfExpress\Inbound\InboundClosingTimeoutCheck;
use App\Console\Commands\Sys\Sync\SyncUserState;
use App\Console\Commands\Sys\SystemReconcile;
use App\Console\Commands\Sys\Temu\Check\OrderPushCheck;
use App\Console\Commands\Sys\Temu\Check\OrderStatusCheck;
use App\Console\Commands\Sys\Temu\Statistics\RoughStatistics;
use App\Console\Commands\Sys\TimingTask;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageCommodity;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageOccupyRelease;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageRack;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Console\Commands\Sys\Tiktok\DispatchOrders;
use App\Console\Commands\Sys\Tiktok\PullOrders;
use App\Console\Commands\UpdateItemCountCommand;
use App\Console\Commands\Sys\Hybrid\HybridOrderJobCheck;
use App\Console\Commands\Sys\Hybrid\AutoCancelHybridJobs;
use App\Console\Commands\Sys\Hybrid\HybridOrderJobsTimeout;
use App\Console\Commands\Ones\AddOrderInfoForInventoryLogCommand;
use App\Console\Commands\Ones\ChannelsZoneToDb;
use App\Console\Commands\Ones\Fixtures\CorrectHybridPickingOrderJobsStateWhichNotScanned;
use App\Console\Commands\Ones\Fixtures\CorrectRobotOrderJobsStateWhichNotScanned;
use App\Console\Commands\Ones\Release\Acl\AssignMenusToRoles;
use App\Console\Commands\Ones\Release\Acl\ConvertCsvToJsonCommand;
use App\Console\Commands\Ones\Release\Acl\ImportAdminPermissionsToDatabase;
use App\Console\Commands\Ones\Release\Acl\SyncAdminRoleMenusFromAdminRolePermissions;
use App\Console\Commands\Ones\Release\Acl\SyncAdminUserMenusFromAdminUserPermissions;
use App\Console\Commands\Ones\Robot\AddW30Totes;
use App\Console\Commands\Ones\HybridPicking\AddWalls;
use App\Console\Commands\Ones\Release\HybridPicking\ChangeHybridPickingOrderJobsState;
use App\Console\Commands\Ones\Robot\ChangeW30ToteToW3X;
use App\Console\Commands\Sys\Label\ValidateOutboundOrdersLabelConsistency;
use App\Console\Commands\Sys\Charge\AutoOutboundWaitingForSortAndSortingOrders;
use App\Console\Commands\Sys\TakeEffectLaterCheckCommand;
use App\Console\Commands\Sys\PollAndCheckHangUpOrders;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [

        // 自动取消未完成的混合拣货作业
        AutoCancelHybridJobs::class,
        // 混合拣货任务检查
        HybridOrderJobCheck::class,
        // 检查混合拣货作业超时未出库
        HybridOrderJobsTimeout::class,
        // --- sys 系统命令 开始 ---
        TimingTask::class,
        // 给 Redis 的 key 增加前缀
        AddPrefixToRedisKey::class,

        // 异步任务相关
        PollAndUpdateTasks::class,
        PollTasksConcurrentLockCleanup::class,
        // 异步任务轮训预警
        PollAndEarlyWarningTasks::class,

        // 对账
        SystemReconcile::class,

        // 同步
        SyncUserState::class,

        // 检测扫描
        VerifyOssFileUrl::class,

        // 库存相关
        PollAndCheckOrderInventory::class,

        // 检查出库单是否卡在中间状态
        PollAndCheckHangUpOrders::class,

        // 扣费相关
        CommodityStoragesMakeSchedules::class,
        TransportStorageHistoryMakeSchedules::class,
        ReturnStorageHistoryMakeSchedules::class,
        LockForSchedulesMaking::class,
        CheckSchedulesMakingSituation::class,
        CalculateUserUncharged::class,

        // 验证出库单 label 一致性
        ValidateOutboundOrdersLabelConsistency::class,

        // --- sys 系统命令 结束 ---

        // --- manual 手动命令 开始 ---
        // 初始化
        InitWarehouse::class,
        InitPackingMaterialStocks::class,
        InitRobotToteAndBin::class,
        AddW30Totes::class,
        AddWalls::class,
        InitShippingZoneAndPriceTable::class,

        // 同步
        SyncEbayOrderByExcel::class,
        SyncOrdersLogisticsStatusV2::class,
        SyncOrdersLogisticsStatusV3::class,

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
        RefreshBatchOrderCaches::class,

        // 一般扣费相关
        MakeSchedule::class,
        ScheduleDoCharge::class,
        DeleteLockForSchedulesMaking::class,
        DeleteUnlockNotifiedKey::class,
        CompareNoSchedules::class,
        ForeseeAllChargeables::class,
        CheckChargeResults::class,
        // 扣费比较
        CompareChargePackageFromUserPanel::class,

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

        // 尺寸校正
        MoveUserCommodityToStackCommand::class,
        // 更新角色权限
        UpdateRolePermissions::class,
        AddPermissionsToRoleNew::class,
        AddPermissionsToAdminUserNew::class,

        // 导出角色权限
        ExportRoleWarehousePermissions::class,
        CopyAllRolesOneWarehousePermissionsToAnotherOne::class,

        // 混合拣货
        CancelHybridPickingOrderJobs::class,
        FinishPickingBatch::class,
        // 基于Horizon队列监控辅助脚本
        QueueMonitorHandling::class,

        // --- manual 手动命令 结束 ---

        // --- ones 一次性命令 开始 ---
        UpdateWarehouseFeatures::class,
        // 单次执行数据修复
        StatisticRepeatLockStockCommoditiesCommand::class,
        // 释放空储位命令
        ReleaseEmptyStorage::class,
        ResetTimestampWithoutTimeZone::class,

        // 修改产品表need_measure字段，判断是否为全仓库首次上架
        AlterCommodityNeedMeasure::class,
        // 批量修改错误签名费订单
        BatchUpdateWrongSignatureFeeOrders::class,
        // 指定订单重新获取水印
        ReprintOutboundOrderWatermark::class,

        // 把「预约入库」权限从「系统工具」移动到「头程单」下面
        AddPermissionsToRoleNewMoveReservationsToWarehouseEntry20241031::class,
        AddPermissionsToAdminUserMoveReservationsToWarehouseEntry20241031::class,
        AddInventoryLockDetailsPermissionsToAdminRole20250213::class,
        UpdateUserEmployeePermission20250306::class,
        AddHybridPickingPermissionsToAdminRole20250608::class,
        AddRefreshItemCountPermissionsToAdminRole20250816::class,
        RemoveDepartedPermissionsFromAdminRoleAndAdminUser20250612::class,
        // 二次分拣权限
        AddHybridPickingResortPermissionsToAdminRole20250923::class,
        AddHybridStatusPermissionsToAdminRole20260305::class,
        AddMoreHybridPickingResortPermissionsToAdminRole20260120::class,
        AddFinancialTransactionsPermissionsToAdminRoleAndUsers20250816::class,
        // 给管理员分配 v3 支持的 ERP 列表权限
        AddV3ERPListPermissionsToAdminRole20250709::class,
        // 给指定管理员设置设置储位允许类型权限
        AddSetWarehouseStorageAllowTypePermissionsToAdminRole20250822::class,
        AddHybridCompleteTaskPermissionsToAdminRole20250819::class,
        AddChargeOrdersPermissionsToAdminRole20250831::class,
        AddOfflineChargePermissionsToAdminRole20251103::class,
        AddDailyTasksPermissionsToAdminRole20260131::class,

        // 分箱优化，新增2个接口权限处理
        AddOrderBoxStorePermissionsToAdminRole20251231::class,
        AddOrderBoxStoreGetPermissionsToAdminRole20251231::class,

        // 「获取出库订单Tracking」权限拆分为：「打印运单」和「自动获取跟踪号」
        AddOutboundOrderPrintLabelAndGetTrackingPermissionsToAdminRole20251201::class,

        // 检查权限分配情况
        PermissionsAssignmentCheck::class,
        RemoveAdminRolePermissionWhichExcess::class,
        AddAdminRolePermissionWhichMissing::class,
        CheckRoleWarehousePermissionsWhichMissingRule::class,

        AddLoadTypeToInboundOrder20250214::class,
        AddMainTicketToSupportTickets20250512::class,
        ChangeSupportTicketsCategoryFromNameToKey20250614::class,

        // 几何相关接口权限
        AddGeometryScanPermissionsToAdminRole20250419::class,

        // 初始化仓库-产品、客户关联数据
        InitWarehouseCommodityAndUserRelation::class,
        // 混合拣货
        EnableHybridPickingForWarehouse::class,
        ChangeW30ToteToW3X::class,

        SetWarehouseStorageLayer::class, // 设置仓库内储位楼层分布
        InitPickingBatchLayer::class, // 初始化拣货批次对应储位层级关系

        CorrectRobotOrderJobsStateWhichNotScanned::class,
        CorrectHybridPickingOrderJobsStateWhichNotScanned::class,

        // host 权限配置导入到数据库
        ImportAdminPermissionsToDatabase::class,
        AssignMenusToRoles::class,
        ConvertCsvToJsonCommand::class,
        // 从管理员角色权限同步管理员角色菜单
        SyncAdminRoleMenusFromAdminRolePermissions::class,
        // 从管理员自定义权限同步管理员自定义菜单
        SyncAdminUserMenusFromAdminUserPermissions::class,

        HandleInboundBoxTrackingAt::class,

        RemoveSaveUserPaymentTermsPermissionsFromAdminRole20251022::class,
        AddSaveUserPaymentTermsPermissionsToAdminUser20251022::class,

        ChangeHybridPickingOrderJobsState::class,

        // --- ones 一次性命令 结束 ---
        CheckCurrencyConsistenceCommand::class, // 定时脚本检验扣费时候的币种和原始订单是否一致
        TranslateDataAbsolutePathToRelativePath::class, // 处理数据库中的绝对路径，将其转换为相对路径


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

        ScatterImportCommand::class,
        CommodityTransferCommand::class, //产品库内转移批量处理
        // 机器人脚本
        CheckTimeoutJobs::class,
        RetryFailedRobotPutawayJobs::class,
        RetryRobotCallback::class,
        RobotOrderJobsTimeout::class,
        AutoCancelRobotJobs::class,

        PgStatStatementsCheck::class,

        CommodityTotalMountedCountCheck::class,

        CommodityTotalMountedCountCheck::class,

        // 大宗小包合并二阶段脚本
        AddTrayStorage::class, // 新增卡板区储位

        //大宗储位3.0修改弃用表名，加上 v1 前缀
        StorageRelationCheck::class,

        // 产品合并脚本
        CheckBuCommodityStateCommand::class, // 辅助查询产品合并当中是否碰到了业务阻碍
        CheckOnlineChargeOrder::class,

        // 新增小包储位
        AddStackStorage1::class,

        SyncSequenceToRedisAndTableCommand::class,
        SyncCacheSequenceToRedisAndTableCommand::class,
        SequenceSyncCheckCommand::class,
        AutoOutboundForUsers::class,
        AutoOutboundEveryday::class,
        AutoOutboundWaitingForSortAndSortingOrders::class,
        AutoCreateRobotPickBatch::class, // 自动创建机器人拣选批次x
        // temu检查
        OrderStatusCheck::class, // 检查订单状态
        RePushErrorRequest::class, // 手动重试temu失败推送
        OrderPushCheck::class, // 检查temu订单推送情况
        // temu统计
        RoughStatistics::class, // temu统计每天的订单数量以及注册用户数量
        // 顺丰检查统计相关
        CustomerLabelOrderPushCheck::class,
        CustomerLabelOrderStatusCheck::class,
        InboundOrderPushCheck::class,
        InboundOrderStatusCheck::class,
        SfRePushErrorRequest::class,
        SfInboundOrderRepush::class,
        TransferOrderPushCheck::class,
        TransferOrderStatusCheck::class,

        FixOldInventoryLogCommodityId::class, // 修改出入库日志历史表，老的产品id没有根据产品合并进行替换的问题
        ClearBulkCommodityData::class, // 一些表里面写死的有BulkCommodity，此脚本清楚这些数据，改为Commodity
        UpdateWarehouseStorageData::class,
        UpdateCommodityWarehousesStorageArea::class,
        OpenAllUserSupportTicketsCommand::class, // 打开所有用户 开通工单功能
        AddCreatorForOnlineChargeOrdersCommand::class, // 为在线充值订单更新创建者
        AddOriginTrackingNumberToTemuQueryBulkBatchOrders::class, // 为temu查询大宗批次订单添加原始跟踪号
        AddReturnOrderDestroyPermissionsToAdminRole20250112::class, // 给管理员分配退件订单删除权限

        // 处理站内信历史数据脚本
        HandleMessageOrderOnHistoryData::class,
        HandleMessageNamespaceHistoryData::class,
        UpdateUserCommodityBarcodeAndSku::class,

        RestoreSequenceRecordsCommand::class, // 手动恢复 sequence_records 表中的序列到 Redis

        // 去掉 delivery 层
        MigrateCommodityToCommodity::class,

        // 头程手动清点脚本
        InboundOrderStockTakeCommand::class,
        // 头程手动上架脚本
        InboundOrderPutAwayCommand::class,
        // 给有扫描出库权限的管理员分配权限
        AddShippingChannelTransformPermissionsToAdminRole20250320::class,
        HandleInboundBoxState::class,
        AddInboundBoxPropressPermissionsToAdminRole20250320::class,
        AddInboundBoxPropressPermissionsToAdminRole20250910::class,

        // 把语言包转换为JSON格式
        ConvertLangToJson::class,
        // TikTok相关
        PullOrders::class,
        DispatchOrders::class,
        UpdateItemCountCommand::class,

        UniUniAndUniUniPlusMerge::class,
        AliyunLogCheck::class,
        // 导入头程箱子信息（大批量数据专用）
        ImportFirstLegShipmentBoxes::class,
        AddWarehouseStorageTransferLogsRole::class,
        AddOrderInfoForInventoryLogCommand::class,
        // 定时查询异步导入任务异常结束并且脏数据未被清理兜底脚本
        BackendTaskImportDel::class,
        // 检查用户的 erp_names 字段是符合预期，并且检查映射是否符合预期
        CheckUsersERPNames::class,
        RepairOutboundOrderERPOrderId::class, // 修复 BulkOutboundOrder 的 erp_order_id 字段

        ChannelsZoneToDb::class, //手动把指定渠道分区表csv数据表更到数据库表channels_zone_table
        KillQueueTask::class, //手动处理异步超时任务
        QueueMonitorCommand::class, //队列积压监控和告警

        // 最后一批渠道属性迁移至数据库
        InitShippingRemoteExtraTable::class, // 初始化偏远地区附加费表存入数据库
        CheckInitShippingMigrate20251005::class, // 第三批渠道属性迁移，检查数据是否准确
        MonitorShippingPropertyCommand::class,
        // SF入库单关单检查脚本
        InboundClosingTimeoutCheck::class,

        // 延迟生效时间检查脚本
        TakeEffectLaterCheckCommand::class,
        ClearLabelOss20251112::class, // 清理过期label
        TimeClearLabelOss::class, // 定期清理label
        ResetLabelOss::class, // 恢复已经删除的 label， 将删除的label 从预删除的目录下移动出来
        // 将包材库存权限分配给指定角色（operation, operation manager）以及超级管理员角色
        AddPackingMaterialStockPermissions::class,


        TimeClearOutboundField::class, // 备份出库单需要清理字段的数据。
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
        //$schedule->command(LockForSchedulesMaking::class, ['--lockSeconds=' . $scheduleLockDuration, "--lockType='Bulk'"])->dailyAt($scheduleLockTime)->onOneServer();

        // 小包储位费
        $schedule->command(CommodityStoragesMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime)->runInBackground()->onOneServer();
        // 大宗按日扣储位费
        $schedule->command(TransportStorageHistoryMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime3)->runInBackground()->onOneServer();
        // 大宗按15天扣储位费
        $schedule->command(ReturnStorageHistoryMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime3)->runInBackground()->onOneServer();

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
        $schedule->command(AliyunLogCheck::class)->dailyAt('23:05');

        // 轮询 锁库存中 的订单
        $schedule->command('sys:poll-and-check-order-inventory')->everyThirtyMinutes()->runInBackground()->withoutOverlapping(20)->onOneServer();

        // 检查出库单是否卡在中间状态
        $schedule->command('sys:poll-and-check-hang-up-orders')->everyThirtyMinutes()->runInBackground()->withoutOverlapping(20)->onOneServer();

        // 修复重复锁定库存商品的 sorting_count
        $schedule->command('ones:statistic-repeat-lock-stock-commodities --fix=1')->hourlyAt(43)->runInBackground()->withoutOverlapping(20)->onOneServer();

        // 计算用户未扣费的总额, 跳过每日执行扣费计划的时间段
        $schedule->command(CalculateUserUncharged::class)->hourly();
        // 检查OSS文件地址是否有效
        $ossVerifyTime = Carbon::parse($scheduleRunTime)->ceilHour()->addHours(2)->format('H:i');
        $schedule->command(VerifyOssFileUrl::class)->weeklyOn(1, $ossVerifyTime)->onOneServer();

        // 同步客户状态
        $schedule->command(SyncUserState::class)->everyFourHours()->appendOutputTo(storage_path("logs/cron-sync-user-state.log"));

        // 异步任务轮询更新
        $schedule->command('sys:backend-task-poll-and-update-tasks')->everyFiveMinutes()->withoutOverlapping(30);
        // 异步任务轮询预警
        $schedule->command('sys:backend-task-poll-early-warning-tasks')->everyMinute()->withoutOverlapping(30);
        // backend-task 并发任务锁 自动解锁 兜底
        $schedule->command('sys:backend-task-poll-tasks-concurrent-lock-cleanup')->everyMinute()->withoutOverlapping(30);
        // 定时查询异步导入任务异常结束并且脏数据未被清理兜底脚本
        $schedule->command('sys:backend-task-import-del')->everyFiveMinutes()->withoutOverlapping(30);
        // 未扣费订单定期扣费 北京时间 9点, 11点，13点，15点各执行一次，防止用户面板出账后给用户解禁
        $schedule->command(UnpaidOrderSchedules::class)->cron('0 9,11,13,15 * * *')->withoutOverlapping()->onOneServer();

        $schedule->command(InventoryCheck::class)->dailyAt('08:10');
        $schedule->command(InventoryCheck2::class)->dailyAt('08:20');
        $schedule->command(InventoryCheck3::class)->dailyAt('08:30');
        $schedule->command(InventoryCheck4::class)->dailyAt('08:40');
        $schedule->command(AutoOutboundForUsers::class)->dailyAt('09:30');

        $schedule->command(TakeEffectLaterCheckCommand::class)->dailyAt('08:00');

        $schedule->command(CheckContainerBackLog::class)->everyThreeHours();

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

        // 暂停机器人自动创建批次
        // $schedule->command(AutoCreateRobotPickBatch::class)->dailyAt('20:45');
        // temu 定时检查
        $schedule->command(OrderStatusCheck::class)->everyFourHours()->runInBackground();
        $schedule->command(OrderPushCheck::class)->everyFourHours()->runInBackground();
        // temu 统计
        $schedule->command(RoughStatistics::class)->dailyAt('11:00')->runInBackground();

        // 顺丰检查统计相关命令
        $schedule->command(CustomerLabelOrderPushCheck::class)->everyFourHours()->runInBackground();
        $schedule->command(CustomerLabelOrderStatusCheck::class)->everyFourHours()->runInBackground();
        $schedule->command(InboundOrderPushCheck::class)->everyFourHours()->runInBackground();
        $schedule->command(InboundOrderStatusCheck::class)->everyFourHours()->runInBackground();
        $schedule->command(TransferOrderPushCheck::class)->everyFourHours()->runInBackground();
        $schedule->command(TransferOrderStatusCheck::class)->everyFourHours()->runInBackground();

        $schedule->command(SequenceSyncCheckCommand::class)->hourly();
        // tiktok 拉取订单 每个小时执行一次 如果任务还在执行则不执行 24小时内互斥
        // $schedule->command(PullOrders::class)->hourly()->runInBackground()->onOneServer()->withoutOverlapping();
        // tiktok 分发订单 每个小时执行一次 如果任务还在执行则不执行 24小时内互斥
        // $schedule->command(DispatchOrders::class)->hourly()->runInBackground()->onOneServer()->withoutOverlapping();

        // 北京时间 每天晚上八点 到 第二天早上6点 ，每小时准点执行一次
        $schedule
            ->command(UpdateItemCountCommand::class)
            ->hourlyAt(0)
            ->between('20:00', '06:00')
            ->runInBackground()
            ->withoutOverlapping(20)->onOneServer();

        // 自动取消超过9个小时未完成的混合拣货作业
        $schedule->command(AutoCancelHybridJobs::class)->hourly();
        // 定期检查混合拣货队列的任务数
        $schedule->command(HybridOrderJobCheck::class)->hourly();
        $schedule->command(RobotOrderJobsTimeout::class)->dailyAt("20:30");
        $schedule->command(HybridOrderJobsTimeout::class)->dailyAt("20:30");

        // 每天定时检查 InboundClosingTimeoutCheck SF 入库单关单超时
        $schedule->command(InboundClosingTimeoutCheck::class)->dailyAt('12:00');
        // 定时间查异步队列积压情况脚本 5分钟 --all 监控所有队列 ，  -- threshold=1000 队列积压阈值  --alert-delay=20 飞书告警超时时间（分钟）
        $schedule->command('queue:backlog-monitor --all --threshold=1 --alert-delay=20')->everyFiveMinutes()->runInBackground();
        $schedule->command(MonitorShippingPropertyCommand::class)->everyMinute();

        // 验证出单订单标签一致性
        $schedule->command(ValidateOutboundOrdersLabelConsistency::class)->dailyAt('20:20'); // 原计划是 20:30 考虑到这个时间段还有其他定时任务开始，为错峰，提前 10 分钟
        // 每天早上 7点半 清理3年前过期label
        $schedule->command(TimeClearLabelOss::class)->dailyAt('07:30');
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
