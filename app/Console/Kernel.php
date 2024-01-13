<?php

namespace App\Console;

use App\Console\Commands\BulkScatterImportCommand;
use App\Console\Commands\LockBulkWaitShipOrderCommand;
use App\Console\Commands\Manuals\AddPermissionToRole;
use App\Console\Commands\Manuals\BulkOrderToNotTransport;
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
use App\Console\Commands\Manuals\ConfirmBulkOutboundOrder;
use App\Console\Commands\Manuals\Data\BulkOutboundOrderDeliveryBoxWeightIdentify;
use App\Console\Commands\Manuals\Data\DimensionsCorrect;
use App\Console\Commands\Manuals\Data\MoveUserCommodityToStackCommand;
use App\Console\Commands\Manuals\Empty\ClearBulkOutboundOrderBoxData;
use App\Console\Commands\Manuals\Empty\EmptyBulkCommodityStorage;
use App\Console\Commands\Manuals\Empty\EmptyCommodityStorage;
use App\Console\Commands\Manuals\Empty\EmptyUserData;
use App\Console\Commands\Manuals\Empty\RemoveBlankForTrackingCommand;
use App\Console\Commands\Manuals\Empty\RemoveLabelsCommand;
use App\Console\Commands\Manuals\Export\BulkCommodityStorageRecords;
use App\Console\Commands\Manuals\Export\CommodityStorageRecords;
use App\Console\Commands\Manuals\Export\ExportBulkCommodityStorage;
use App\Console\Commands\Manuals\Export\ExportBulkOrder;
use App\Console\Commands\Manuals\Export\ExportCode;
use App\Console\Commands\Manuals\Export\ExportCommodityStorage;
use App\Console\Commands\Manuals\Export\OutboundOrders;
use App\Console\Commands\Manuals\FindBulkCommodityLog;
use App\Console\Commands\Manuals\Import\ImportOSMOrder;
use App\Console\Commands\Manuals\Init\InitForStrongPw;
use App\Console\Commands\Manuals\Init\InitNextPaidAtCharging;
use App\Console\Commands\Manuals\Init\InitWarehouse;
use App\Console\Commands\Manuals\Init\InitWarehouseHandleItems;
use App\Console\Commands\Manuals\Inventory\AccountingOldWaitForSort;
use App\Console\Commands\Manuals\Inventory\CompletOldCommodityWarehouses;
use App\Console\Commands\Manuals\Inventory\ReLockStockOutboundOrder;
use App\Console\Commands\Manuals\Inventory\ScanMountedVsSorting;
use App\Console\Commands\Manuals\Inventory\ScanOldSortingCount;
use App\Console\Commands\Manuals\Inventory\UpdateOldSortingCount;
use App\Console\Commands\Manuals\Match\MatchBulkOutboundOrderWatermark;
use App\Console\Commands\Manuals\Match\MatchBulkStorageTruckToNormal;
use App\Console\Commands\Manuals\Match\MatchBulkWarehouseStorage;
use App\Console\Commands\Manuals\Match\MatchCommoditySortingCount;
use App\Console\Commands\Manuals\Match\MatchOutboundOrderWarehouseID;
use App\Console\Commands\Manuals\MountedCount\AdjustTotalMountedCount;
use App\Console\Commands\Manuals\MountedCount\BatchSpecScatPutAway;
use App\Console\Commands\Manuals\MountedCount\OutputMountedGtStorageCount;
use App\Console\Commands\Manuals\MountedCount\OutputStorageCountDiff;
use App\Console\Commands\Manuals\MountedCount\ScanStorageCountDiff;
use App\Console\Commands\Manuals\MountedCount\Transport2NotTransport;
use App\Console\Commands\Manuals\Permissions\UpdateRolePermissions;
use App\Console\Commands\Manuals\PutAwayWarehouseEntry;
use App\Console\Commands\Manuals\Scan\ScanBulkWarehousesPutStorageBatch;
use App\Console\Commands\Manuals\Scan\ScanOutboundOrder;
use App\Console\Commands\Manuals\Send\SendShippingRequest;
use App\Console\Commands\Manuals\Send\SendZFilesRequest;
use App\Console\Commands\Manuals\Sync\SyncCommodityStockCount;
use App\Console\Commands\Manuals\Sync\SyncEbayOrderByExcel;
use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatus;
use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatusV2;
use App\Console\Commands\Manuals\Sync\SyncOrdersMaBang;
use App\Console\Commands\Manuals\Sync\SyncOrdersWayfair;
use App\Console\Commands\Manuals\Sync\SyncProductsMabang;
use App\Console\Commands\Manuals\Sync\SyncWarehouseHandleItems;
use App\Console\Commands\Manuals\User\ChangeContactInfo;
use App\Console\Commands\Manuals\User\CreateEmailTokenForNull;
use App\Console\Commands\Manuals\User\EmailForStrongPw;
use App\Console\Commands\Manuals\User\ScanStrongPw;
use App\Console\Commands\Manuals\User\SendVerifyEmail;
use App\Console\Commands\Manuals\Wechat\UpdateWechatOfficalMenu;
use App\Console\Commands\MoveBulkOutboundNewBarcodeToTableCommand;
use App\Console\Commands\Ones\AddFedexGroundLargeChannelToWarehouseBindChannels;
use App\Console\Commands\Ones\CreateWarehouseEntry;
use App\Console\Commands\Ones\CalcOutboundOrderItemCountCommand;
use App\Console\Commands\Ones\Currency\ChangeCadWarehouseChannel;
use App\Console\Commands\Ones\Currency\CheckInitCadData;
use App\Console\Commands\Ones\Currency\CheckWarehouseStoreCurrencyErrorCommand;
use App\Console\Commands\Ones\Currency\InitCadCurrencyData;
use App\Console\Commands\Ones\Currency\InitCadCurrencyReturnMoney;
use App\Console\Commands\Ones\Currency\InitCadCurrencyWarehouse;
use App\Console\Commands\Ones\Currency\InitCadPackingMaterials;
use App\Console\Commands\Ones\Currency\InitUpdateOrderCurrency;
use App\Console\Commands\Ones\Currency\InitWarehouseBindChannelKeyCommand;
use App\Console\Commands\Ones\Currency\RollBackCadCurrency;
use App\Console\Commands\Ones\Currency\RollBackCadReturnMoney;
use App\Console\Commands\Ones\DealLockOutboundOrderErrorCommand;
use App\Console\Commands\Ones\DeleteWarehouseEntryBefore202306Command;
use App\Console\Commands\Ones\FillPutOnCountBackToEntryItemsTableCommand;
use App\Console\Commands\Ones\Fixtures\AddWIdToBatchOutboundOrders;
use App\Console\Commands\Ones\Fixtures\BulkOrder\CombineOrderTypes;
use App\Console\Commands\Ones\Fixtures\FixOutboundActualDImensions;
use App\Console\Commands\Ones\Fixtures\FixPutOnAtWhenCommodityToBulk20230215;
use App\Console\Commands\Ones\Fixtures\MismatchBox\DealVoidEntryBox;
use App\Console\Commands\Ones\Fixtures\ProcessAliOrdersCharge;
use App\Console\Commands\Ones\Fixtures\ProcessBulkStorageRecord;
use App\Console\Commands\Ones\Fixtures\ProcessImageUrl;
use App\Console\Commands\Ones\Fixtures\PutStorageBatch\RestoreBulkWarehousesPutStorageBatch;
use App\Console\Commands\Ones\Fixtures\ReplaceOutboundTransportBoxes;
use App\Console\Commands\Ones\Fixtures\RestoreSourceIdToWarehouseStorageCommodities;
use App\Console\Commands\Ones\Fixtures\RevertTransportBulkWarehouseEntry;
use App\Console\Commands\Ones\Handle81924BulkOutboundOrderChangeTrackingAndCharge;
use App\Console\Commands\Ones\Handle82793BulkOrderOut;
use App\Console\Commands\Ones\Handle82793BulkWarehouse;
use App\Console\Commands\Ones\Handle82793BulkWarehousePutAway;
use App\Console\Commands\Ones\InitCurrencyCommand;
use App\Console\Commands\Ones\MigrateLogisticsToNewTableCommand;
use App\Console\Commands\Ones\Robot\ClassifyWaitingForSortOutboundOrders;
use App\Console\Commands\Ones\Robot\InitRobotToteAndBin;
use App\Console\Commands\Ones\StatisticRepeatLockStockCommoditiesCommand;
use App\Console\Commands\Ones\Temp\Export\ExportOutboundOrderHandleData;
use App\Console\Commands\Ones\Temp\TempHandleBulkWarehouseEntryCountData;
use App\Console\Commands\Ones\Temp\TempHandleWarehouseEntryCountData;
use App\Console\Commands\Ones\Temp\TempHandleWarehouseGmtOffset;
use App\Console\Commands\Ones\Warehouse3\AddAdminPermissions;
use App\Console\Commands\Ones\Warehouse3\AddStackStorage1;
use App\Console\Commands\Ones\Warehouse3\Check\CheckCommodityArea;
use App\Console\Commands\Ones\Warehouse3\Check\CheckRackStorageStatus;
use App\Console\Commands\Ones\Warehouse3\Check\CheckStackStorageCreateExits;
use App\Console\Commands\Ones\Warehouse3\Check\CheckStorageTakeData;
use App\Console\Commands\Ones\Warehouse3\CheckContainerBackLog;
use App\Console\Commands\Ones\Warehouse3\CommodityRemArea;
use App\Console\Commands\Ones\Warehouse3\InitCommodityArea;
use App\Console\Commands\Ones\Warehouse3\InitOrderBacklog;
use App\Console\Commands\Ones\Warehouse3\InitOrderBacklogCheck;
use App\Console\Commands\Ones\Warehouse3\InitWarehouseStorageAreaRack;
use App\Console\Commands\Ones\Warehouse3\InitWarehouseStorageTakeBatch;
use App\Console\Commands\Ones\Warehouse3\RollBack\RollBackStackStorage;
use App\Console\Commands\Sys\CalculateUserUncharged;
use App\Console\Commands\Sys\Charge\BulkPutCommodityBatchMakeSchedules;
use App\Console\Commands\Sys\Charge\BulkTransportStorageHistoryMakeSchedules;
use App\Console\Commands\Sys\Charge\CheckSchedulesMakingSituation;
use App\Console\Commands\Sys\Charge\CommodityStoragesMakeSchedules;
use App\Console\Commands\Sys\Charge\LockForSchedulesMaking;
use App\Console\Commands\Sys\Charge\ReturnBulkStorageHistoryMakeSchedules;
use App\Console\Commands\Sys\Charge\UnpaidOrderSchedules;
use App\Console\Commands\Sys\Check\InventoryCheck;
use App\Console\Commands\Sys\Check\InventoryCheck2;
use App\Console\Commands\Sys\Check\InventoryCheck3;
use App\Console\Commands\Sys\Check\PgStatStatementsCheck;
use App\Console\Commands\Sys\Currency\CheckCurrencyConsistenceCommand;
use App\Console\Commands\Sys\PollAndCheckOrderInventory;
use App\Console\Commands\Sys\PollAndUpdateTasks;
use App\Console\Commands\Sys\Robot\CheckTimeoutJobs;
use App\Console\Commands\Sys\Robot\RetryFailedRobotPutawayJobs;
use App\Console\Commands\Sys\Robot\RetryRobotCallback;
use App\Console\Commands\Sys\Scan\VerifyOssFileUrl;
use App\Console\Commands\Sys\Sync\SyncAliOrdersInfo;
use App\Console\Commands\Sys\Sync\SyncAliOrdersLogistics;
use App\Console\Commands\Sys\Sync\SyncUserState;
use App\Console\Commands\Sys\SystemReconcile;
use App\Console\Commands\Sys\TimingTask;
use App\Console\Commands\Sys\Warehouse3\CheckStorageCommodityBatchInfo;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageCommodity;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageOccupyRelease;
use App\Console\Commands\Sys\Warehouse3\CheckWarehouseStorageRack;
use App\Services\Charge\Schedule\ScheduleServer;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Tests\Console\Commands\MoveUserCommodityToStackCommandTest;
use App\Console\Commands\Ones\Temp\Permissions\AddAdminPermissions1222;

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
        SyncAliOrdersLogistics::class,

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
        InitWarehouseHandleItems::class,
        InitNextPaidAtCharging::class,
        InitWarehouse::class,
        InitForStrongPw::class,
        InitRobotToteAndBin::class,

        // 同步
        SyncWarehouseHandleItems::class,
        SyncCommodityStockCount::class,
        SyncOrdersLogisticsStatus::class,
        SyncOrdersLogisticsStatusV2::class,
        SyncProductsMabang::class,
        SyncOrdersMaBang::class,
        SyncOrdersWayfair::class,
        SyncEbayOrderByExcel::class,

        // 微信
        UpdateWechatOfficalMenu::class,

        // 用户相关
        CreateEmailTokenForNull::class,
        SendVerifyEmail::class,
        ChangeContactInfo::class,
        ScanStrongPw::class,
        EmailForStrongPw::class,

        // 导出
        ExportCode::class,
        ExportBulkOrder::class,
        OutboundOrders::class,
        CommodityStorageRecords::class,
        BulkCommodityStorageRecords::class,
        ExportCommodityStorage::class,
        ExportBulkCommodityStorage::class,

        // 导入
        ImportOSMOrder::class,

        // 缓存相关
        RefreshBulkOutboundOrderCaches::class,
        RefreshBatchOrderCaches::class,

        // 一般扣费相关
        MakeSchedule::class,
        ScheduleDoCharge::class,
        // BulkStorageBoxItemMakeSchedules::class,
        DeleteLockForSchedulesMaking::class,
        DeleteUnlockNotifiedKey::class,
        CompareNoSchedules::class,
        ForeseeAllChargeables::class,
        CheckChargeResults::class,

        // 库存相关
        ScanOldSortingCount::class,
        ScanMountedVsSorting::class,
        UpdateOldSortingCount::class,
        AccountingOldWaitForSort::class,
        CompletOldCommodityWarehouses::class,
        ReLockStockOutboundOrder::class,


        // 清空数据
        EmptyCommodityStorage::class,
        EmptyBulkCommodityStorage::class,
        EmptyUserData::class,
        RemoveLabelsCommand::class,
        RemoveBlankForTrackingCommand::class,
        ClearBulkOutboundOrderBoxData::class,

        // 修复校正
        MatchBulkWarehouseStorage::class,
        MatchBulkStorageTruckToNormal::class,
        MatchCommoditySortingCount::class,
        MatchBulkOutboundOrderWatermark::class,
        MatchOutboundOrderWarehouseID::class,

        // 已上架库存
        ScanStorageCountDiff::class,
        OutputStorageCountDiff::class,
        OutputMountedGtStorageCount::class,
        AdjustTotalMountedCount::class,
        Transport2NotTransport::class,
        BatchSpecScatPutAway::class,

        // 手动发送请求
        SendShippingRequest::class,
        SendZFilesRequest::class,

        // 检测扫描
        ScanBulkWarehousesPutStorageBatch::class,
        ScanOutboundOrder::class,

        // 其他
        BulkOrderToNotTransport::class,
        FindBulkCommodityLog::class,
        AddPermissionToRole::class,
        ConfirmBulkOutboundOrder::class,

        // 尺寸校正
        DimensionsCorrect::class,
        BulkOutboundOrderDeliveryBoxWeightIdentify::class, // 大宗出库单箱子重量单位识别
        MoveUserCommodityToStackCommand::class,
        // 更新角色权限
        UpdateRolePermissions::class,
        // --- manual 手动命令 结束 ---
        PutAwayWarehouseEntry::class,

        // --- ones 一次性命令 开始 ---
        CreateWarehouseEntry::class,
        Handle82793BulkWarehousePutAway::class,
        Handle82793BulkWarehouse::class,
        Handle82793BulkOrderOut::class,
        Handle81924BulkOutboundOrderChangeTrackingAndCharge::class,
        DealLockOutboundOrderErrorCommand::class,
        ExportOutboundOrderHandleData::class,
        ClassifyWaitingForSortOutboundOrders::class,

        // 单次执行数据修复
        AddWIdToBatchOutboundOrders::class,
        CombineOrderTypes::class,
        RevertTransportBulkWarehouseEntry::class,
        ProcessImageUrl::class,
        ProcessBulkStorageRecord::class,
        ProcessAliOrdersCharge::class,
        ReplaceOutboundTransportBoxes::class,
        RestoreBulkWarehousesPutStorageBatch::class,
        RestoreSourceIdToWarehouseStorageCommodities::class,
        DealVoidEntryBox::class,
        MigrateLogisticsToNewTableCommand::class,
        FixPutOnAtWhenCommodityToBulk20230215::class,
        FixOutboundActualDImensions::class,
        StatisticRepeatLockStockCommoditiesCommand::class,
        InitCadCurrencyData::class,
        InitCadPackingMaterials::class,
        InitCadCurrencyReturnMoney::class,
        InitCadCurrencyWarehouse::class,
        ChangeCadWarehouseChannel::class,
        InitUpdateOrderCurrency::class,
        CheckInitCadData::class,
        RollBackCadReturnMoney::class,
        RollBackCadCurrency::class,
        AddFedexGroundLargeChannelToWarehouseBindChannels::class,
        CommodityRemArea::class,
        // --- ones 一次性命令 结束 ---
        LockBulkWaitShipOrderCommand::class,
        InitCurrencyCommand::class, // 多币种上线后初始化各个表里面的币种参数
        InitWarehouseBindChannelKeyCommand::class, // 初始化 仓库绑定渠道表的数据
        CheckWarehouseStoreCurrencyErrorCommand::class, // 一次性脚本，多币种staging环境检测一下储位仓库和币种不一致的错误
        CheckCurrencyConsistenceCommand::class, // 定时脚本检验扣费时候的币种和原始订单是否一致
        TempHandleWarehouseGmtOffset::class,  // 临时修改仓库gmt_offset字段
        AddAdminPermissions1222::class,  // 临时处理新增菜单的权限
        TempHandleWarehouseEntryCountData::class, // 临时处理仓库入库单新增字段数据
        TempHandleBulkWarehouseEntryCountData::class, // 临时处理大宗 仓库入库单新增字段数据


        // 库存连续性校验
        InventoryCheck::class,
        InventoryCheck2::class,
        InventoryCheck3::class,
        CalcOutboundOrderItemCountCommand::class,

        // 未扣费订单定期扣费
        UnpaidOrderSchedules::class,

        // 储位3.0初始化脚本
        InitWarehouseStorageAreaRack::class,
        InitCommodityArea::class,
        InitWarehouseStorageTakeBatch::class,
        AddStackStorage1::class,
        InitOrderBacklog::class,
        AddAdminPermissions::class, // 权限相关
        // 储位3.0 回滚脚本
        RollBackStackStorage::class,
        // 储位3.0 检测脚本
        CheckContainerBackLog::class,
        CheckRackStorageStatus::class,
        CheckStackStorageCreateExits::class,
        CheckCommodityArea::class,
        CheckStorageTakeData::class,
        AddAdminPermissions::class, // 权限相关
        InitOrderBacklogCheck::class,
        CheckStorageCommodityBatchInfo::class,
        CheckWarehouseStorageOccupyRelease::class,
        CheckWarehouseStorageRack::class,
        CheckWarehouseStorageCommodity::class,
        FillPutOnCountBackToEntryItemsTableCommand::class,
        DeleteWarehouseEntryBefore202306Command::class,

        BulkScatterImportCommand::class,
        CommodityScatterImportCommand::class,
        // 机器人脚本
        CheckTimeoutJobs::class,
        RetryFailedRobotPutawayJobs::class,
        RetryRobotCallback::class,

        PgStatStatementsCheck::class,
        MoveBulkOutboundNewBarcodeToTableCommand::class,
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
        $schedule->command(BulkPutCommodityBatchMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime2)->runInBackground()->onOneServer();
        // 大宗按日扣储位费
        $schedule->command(BulkTransportStorageHistoryMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime3)->runInBackground()->onOneServer();
        // 大宗按15天扣储位费
        $schedule->command(ReturnBulkStorageHistoryMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime3)->runInBackground()->onOneServer();

        //不断检查计划情况、解锁等。启动的时候应该比扣费计划晚。
        $schedule->command(CheckSchedulesMakingSituation::class, ["--symbol='{$symbol}'"])->everyMinute()->between($scheduleCheckStart, $scheduleCheckEnd)->runInBackground()->onOneServer();
        //}}}

        // 检测每日扣费币种是否前后一致
        $schedule->command(CheckCurrencyConsistenceCommand::class, ["--symbol='{$symbol}'", "--sendType='feiShu'"])->dailyAt('23:50')->runInBackground()->onOneServer();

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
        $schedule->command(SyncAliOrdersLogistics::class)->everyFourHours()->appendOutputTo(storage_path("logs/cronSyncAliOrdersLogistics.log"));

        // 同步客户状态
        $schedule->command(SyncUserState::class)->everyFourHours()->appendOutputTo(storage_path("logs/cron-sync-user-state.log"));

        // 异步任务轮询更新
        $schedule->command('sys:backend-task-poll-and-update-tasks')->everyFiveMinutes()->withoutOverlapping(30);

        // 未扣费订单定期扣费
        $schedule->command(UnpaidOrderSchedules::class, ['--type' => 'outbound'])->dailyAt(UnpaidOrderSchedules::$time)->onOneServer();
        $schedule->command(UnpaidOrderSchedules::class, ['--type' => 'bulk'])->dailyAt(UnpaidOrderSchedules::$time)->onOneServer();

        $schedule->command(InventoryCheck::class)->dailyAt('08:10');
        $schedule->command(InventoryCheck2::class)->dailyAt('08:20');
        $schedule->command(InventoryCheck3::class)->dailyAt('08:30');

        $schedule->command(CheckContainerBackLog::class)->everyTenMinutes();

        // 储位3.0 的几个检查项
//        $schedule->command('manuals:warehouse3:check-storage-commodity-batch-info --sendType=feiShu')->everyTwoHours();
        $schedule->command('manuals:warehouse3:check-warehouses-storage-occupy-release --sendType=feiShu')->everyTwoHours();
        $schedule->command('sys:check-warehouse-storage-rack')->everyTwoHours();
        $schedule->command('sys:check-warehouse3-storage-commodity')->everyThirtyMinutes();
        // 扣费完成后,机器人自动重试上架任务
        // $schedule->command(RetryFailedRobotPutawayJobs::class)->dailyAt($scheduleCheckEnd);
        $schedule->command(CheckTimeoutJobs::class)->dailyAt($scheduleCheckEnd);

        //每天使用pg_stat_statements插件统计耗时SQL发出巡查
        $schedule->command(PgStatStatementsCheck::class)->dailyAt('07:10');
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
