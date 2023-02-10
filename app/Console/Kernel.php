<?php

namespace App\Console;

use App\Console\Commands\Charge\BulkPutCommodityBatchMakeSchedules;
use App\Console\Commands\Charge\BulkTransportStorageHistoryMakeSchedules;
use App\Console\Commands\Charge\CheckChargeResults;
use App\Console\Commands\Charge\CheckSchedulesMakingSituation;
use App\Console\Commands\Charge\CommodityStoragesMakeSchedules;
use App\Console\Commands\Charge\CompareNoSchedules;
use App\Console\Commands\Charge\DeleteLockForSchedulesMaking;
use App\Console\Commands\Charge\DeleteUnlockNotifiedKey;
use App\Console\Commands\Charge\ForeseeAllChargeables;
use App\Console\Commands\Charge\LockForSchedulesMaking;
use App\Console\Commands\Charge\MakeSchedule;
use App\Console\Commands\Charge\ReturnBulkStorageHistoryMakeSchedules;
use App\Console\Commands\Charge\ScheduleDoCharge;
use App\Console\Commands\DealLockOutboundOrderErrorCommand;
use App\Console\Commands\ExportCode;
use App\Console\Commands\Fixtures\AddWIdToBatchOutboundOrders;
use App\Console\Commands\Manuals\AddPermissionToRole;
use App\Console\Commands\Manuals\CreateWarehouseEntry;
use App\Console\Commands\Manuals\EmptyUserData;
use App\Console\Commands\Manuals\ExportBulkOrder;
use App\Console\Commands\Manuals\ExportCommodityStorage;
use App\Console\Commands\Manuals\ExportBulkCommodityStorage;
use App\Console\Commands\Manuals\EmptyBulkCommodityStorage;
use App\Console\Commands\Manuals\EmptyCommodityStorage;
use App\Console\Commands\Manuals\FindBulkCommodityLog;
use App\Console\Commands\Manuals\ImportOSMOrder;
use App\Console\Commands\Manuals\InitWarehouse;
use App\Console\Commands\Manuals\MatchBulkOutboundOrderWatermark;
use App\Console\Commands\Manuals\MatchBulkStorageTruckToNormal;
use App\Console\Commands\Manuals\MatchBulkWarehouseStorage;
use App\Console\Commands\Manuals\MatchCommoditySortingCount;
use App\Console\Commands\Manuals\MatchOutboundOrderWarehouseID;
use App\Console\Commands\Manuals\ScanOutboundOrder;
use App\Console\Commands\Manuals\Handle82793BulkWarehousePutAway;
use App\Console\Commands\Manuals\Handle82793BulkWarehouse;
use App\Console\Commands\Manuals\Handle82793BulkOrderOut;
use App\Console\Commands\Manuals\SendShippingRequest;
use App\Console\Commands\Manuals\SendZFilesRequest;
use App\Console\Commands\MigrateLogisticsToNewTableCommand;
use App\Console\Commands\RemoveBlankForTrackingCommand;
use App\Console\Commands\RemoveLabelsCommand;
use App\Console\Commands\SyncAliOrdersInfo;
use App\Console\Commands\SyncAliOrdersLogistics;
use App\Console\Commands\SyncCommodityStockCount;
use App\Console\Commands\SyncEbayOrderByExcel;
use App\Console\Commands\SyncOrdersLogisticsStatus;
use App\Console\Commands\SyncOrdersLogisticsStatusV2;
use App\Console\Commands\SyncOrdersMaBang;
use App\Console\Commands\SyncOrdersWayfair;
use App\Console\Commands\SyncProductsMabang;
use App\Console\Commands\SyncUserState;
use App\Console\Commands\SyncWarehouseHandleItems;
use App\Console\Commands\SystemReconcile;
use App\Console\Commands\TimingTask;
use App\Console\Commands\UpdateWechatOfficalMenu;
use App\Console\Commands\CalculateUserUncharged;
use App\Console\Commands\ClearBulkOutboundOrderBoxData;
use App\Console\Commands\ConfirmBulkOutboundOrder;
use App\Console\Commands\Manuals\Handle81924BulkOutboundOrderChangeTrackingAndCharge;
use App\Console\Commands\Manuals\Inventory\ReLockStockOutboundOrder;
<<<<<<< HEAD
use App\Console\Commands\User\SendVerifyEmail;
=======
use App\Console\Commands\Manuals\Match\MatchBulkOutboundOrderWatermark;
use App\Console\Commands\Manuals\Match\MatchBulkStorageTruckToNormal;
use App\Console\Commands\Manuals\Match\MatchBulkWarehouseStorage;
use App\Console\Commands\Manuals\Match\MatchCommoditySortingCount;
use App\Console\Commands\Manuals\Match\MatchOutboundOrderWarehouseID;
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
use App\Console\Commands\Ones\CreateWarehouseEntry;
use App\Console\Commands\Ones\DealLockOutboundOrderErrorCommand;
use App\Console\Commands\Ones\Fixtures\AddWIdToBatchOutboundOrders;
use App\Console\Commands\Ones\Fixtures\BulkOrder\CombineOrderTypes;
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
use App\Console\Commands\Ones\MigrateLogisticsToNewTableCommand;
use App\Console\Commands\Sys\Charge\BulkPutCommodityBatchMakeSchedules;
use App\Console\Commands\Sys\Charge\BulkTransportStorageHistoryMakeSchedules;
use App\Console\Commands\Sys\Charge\CheckSchedulesMakingSituation;
use App\Console\Commands\Sys\Charge\CommodityStoragesMakeSchedules;
use App\Console\Commands\Sys\Charge\LockForSchedulesMaking;
use App\Console\Commands\Sys\Charge\ReturnBulkStorageHistoryMakeSchedules;
use App\Console\Commands\Sys\Scan\VerifyOssFileUrl;
use App\Console\Commands\Sys\Sync\SyncAliOrdersInfo;
use App\Console\Commands\Sys\Sync\SyncAliOrdersLogistics;
use App\Console\Commands\Sys\Sync\SyncUserState;
use App\Console\Commands\Sys\PollAndCheckOrderInventory;
use App\Console\Commands\Sys\PollAndUpdateTasks;
use App\Console\Commands\Sys\SystemReconcile;
use App\Console\Commands\Sys\TimingTask;
use App\Console\Commands\Sys\CalculateUserUncharged;
use App\Console\Commands\Manuals\Data\DimensionsCorrect;
use App\Console\Commands\TccMonitorCommand;
>>>>>>> 8a6323d2 (enhance/尺寸校正脚本与异常信息优化)
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Services\Charge\Schedule\ScheduleServer;
use Carbon\Carbon;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        Commands\User\CreateEmailTokenForNull::class,
        // 定时执行
        SyncProductsMabang::class,
        SyncOrdersMaBang::class,
        SyncOrdersWayfair::class,
        SyncOrdersLogisticsStatus::class,
        SyncCommodityStockCount::class,
        SyncWarehouseHandleItems::class,
        SyncUserState::class,

        TimingTask::class,

        // ali
        SyncAliOrdersInfo::class,
        SyncAliOrdersLogistics::class,

        //微信
        UpdateWechatOfficalMenu::class,

        ExportCode::class,
        ExportBulkOrder::class,
        SystemReconcile::class,

        // 缓存相关
        Commands\Caches\RefreshBulkOutboundOrderCaches::class,
        Commands\Caches\RefreshBatchOrderCaches::class,

        // 一般扣费相关
        MakeSchedule::class,
        ScheduleDoCharge::class,
        CommodityStoragesMakeSchedules::class,
        //BulkStorageBoxItemMakeSchedules::class,
        BulkPutCommodityBatchMakeSchedules::class,
        BulkTransportStorageHistoryMakeSchedules::class,
        ReturnBulkStorageHistoryMakeSchedules::class,
        LockForSchedulesMaking::class,
        CheckSchedulesMakingSituation::class,
        DeleteLockForSchedulesMaking::class,
        DeleteUnlockNotifiedKey::class,
        CompareNoSchedules::class,
        ForeseeAllChargeables::class,
        CheckChargeResults::class,
        CalculateUserUncharged::class,

        // 库存相关
        Commands\Inventory\PollAndCheckOrderInventory::class,
        Commands\Inventory\ScanOldSortingCount::class,
        Commands\Inventory\ScanMountedVsSorting::class,
        Commands\Inventory\UpdateOldSortingCount::class,
        Commands\Inventory\AccountingOldWaitForSort::class,
        Commands\Inventory\CompletOldCommodityWarehouses::class,
        ReLockStockOutboundOrder::class,

        // 用户相关
        SendVerifyEmail::class,
        Commands\User\ChangeContactInfo::class,

        // 异步任务相关
        Commands\BackendTask\PollAndUpdateTasks::class,

        // 手动执行
        Commands\Manuals\BulkOrderToNotTransport::class,
        EmptyUserData::class,
        CreateWarehouseEntry::class,
        ExportCommodityStorage::class,
        ExportBulkCommodityStorage::class,
        EmptyCommodityStorage::class,
        EmptyBulkCommodityStorage::class,
        ImportOSMOrder::class,
        MatchBulkWarehouseStorage::class,
        MatchBulkStorageTruckToNormal::class,
        MatchCommoditySortingCount::class,
        MatchBulkOutboundOrderWatermark::class,
        MatchOutboundOrderWarehouseID::class,
        ScanOutboundOrder::class,
<<<<<<< HEAD
        InitWarehouse::class,
=======

        // 其他
        BulkOrderToNotTransport::class,
        FindBulkCommodityLog::class,
        AddPermissionToRole::class,
        ConfirmBulkOutboundOrder::class,

        // 尺寸校正
        DimensionsCorrect::class,
        // --- manual 手动命令 结束 ---

        // --- ones 一次性命令 开始 ---
        CreateWarehouseEntry::class,
>>>>>>> 8a6323d2 (enhance/尺寸校正脚本与异常信息优化)
        Handle82793BulkWarehousePutAway::class,
        Handle82793BulkWarehouse::class,
        Handle82793BulkOrderOut::class,
        Handle81924BulkOutboundOrderChangeTrackingAndCharge::class,
        SendShippingRequest::class,
        SendZFilesRequest::class,
        FindBulkCommodityLog::class,
        AddWIdToBatchOutboundOrders::class,
        Commands\Manuals\MountedCount\ScanStorageCountDiff::class,
        Commands\Manuals\MountedCount\OutputStorageCountDiff::class,
        Commands\Manuals\MountedCount\OutputMountedGtStorageCount::class,
        Commands\Manuals\MountedCount\AdjustTotalMountedCount::class,
        Commands\Manuals\ScanBulkWarehousesPutStorageBatch::class,
        Commands\Manuals\ScanStrongPw::class,
        Commands\Manuals\EmailForStrongPw::class,
        Commands\Manuals\InitForStrongPw::class,
        Commands\Manuals\MountedCount\Transport2NotTransport::class,
        Commands\Manuals\MountedCount\BatchSpecScatPutAway::class,
        Commands\Manuals\VerifyOssFileUrl::class,

        // 单次执行数据修复
        Commands\Fixtures\BulkOrder\CombineOrderTypes::class,
        Commands\Fixtures\InitWarehouseHandleItems::class,
        Commands\Fixtures\InitNextPaidAtCharging::class,
        Commands\Fixtures\RevertTransportBulkWarehouseEntry::class,
        Commands\Export\OutboundOrders::class,
        Commands\Export\CommodityStorageRecords::class,
        Commands\Export\BulkCommodityStorageRecords::class,
        Commands\Fixtures\ProcessImageUrl::class,
        Commands\Fixtures\ProcessBulkStorageRecord::class,
        Commands\Fixtures\ProcessAliOrdersCharge::class,

        Commands\Fixtures\ReplaceOutboundTransportBoxes::class,
        Commands\Fixtures\PutStorageBatch\RestoreBulkWarehousesPutStorageBatch::class,
        SyncOrdersLogisticsStatusV2::class,
        MigrateLogisticsToNewTableCommand::class,
        Commands\Fixtures\RestoreSourceIdToWarehouseStorageCommodities::class,
        RemoveLabelsCommand::class,
        AddPermissionToRole::class,

        Commands\Fixtures\MismatchBox\DealVoidEntryBox::class,
        ClearBulkOutboundOrderBoxData::class,
        ConfirmBulkOutboundOrder::class,
        RemoveBlankForTrackingCommand::class,


        SyncEbayOrderByExcel::class,
        DealLockOutboundOrderErrorCommand::class,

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


        $schedule->command('horizon:snapshot')->everyFiveMinutes();
        $schedule->command(SystemReconcile::class)->dailyAt('00:05');

        // 轮询 锁库存中 的订单
        $schedule->command('inventory:PollAndCheckOrderInventory')->everyMinute()->runInBackground()->withoutOverlapping(20)->onOneServer();

        // 计算用户未扣费的总额 , 跳过每日执行扣费计划的时间段
        $scheduleSkipStart = Carbon::parse($scheduleRunTime)->ceilHour()->subSeconds(360)->format('H:i'); // 16:54
        $scheduleSkipEnd = Carbon::parse($scheduleRunTime)->ceilHour()->addSeconds(3900)->format('H:i'); // 18:05
        $schedule->command(CalculateUserUncharged::class)->hourly()->unlessBetween($scheduleSkipStart, $scheduleSkipEnd);
        // 检查OSS文件地址是否有效
        $ossVerifyTime = Carbon::parse($scheduleRunTime)->ceilHour()->addHours(2)->format('H:i');
        $schedule->command(Commands\Manuals\VerifyOssFileUrl::class)->weeklyOn(1, $ossVerifyTime)->onOneServer();

        // 同步阿里订单信息和物流信息
        $schedule->command(SyncAliOrdersInfo::class)->twiceDaily(1, 13)->appendOutputTo(storage_path("logs/cronSyncAliOrdersInfo.log"));
        $schedule->command(SyncAliOrdersLogistics::class)->everyFourHours()->appendOutputTo(storage_path("logs/cronSyncAliOrdersLogistics.log"));

        // 同步客户状态
        $schedule->command(SyncUserState::class)->everyFourHours()->appendOutputTo(storage_path("logs/cron-sync-user-state.log"));

        // 异步任务轮询更新
        $schedule->command('backendTask:PollAndUpdateTasks')->everyFiveMinutes()->withoutOverlapping(30);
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
