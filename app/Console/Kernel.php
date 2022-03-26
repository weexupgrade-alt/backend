<?php

namespace App\Console;

use App\Console\Commands\Charge\BulkStorageBoxItemMakeSchedules;
use App\Console\Commands\Charge\BulkTransportStorageHistoryMakeSchedules;
use App\Console\Commands\Charge\CheckSchedulesMakingSituation;
use App\Console\Commands\Charge\CommodityStoragesMakeSchedules;
use App\Console\Commands\Charge\CompareNoSchedules;
use App\Console\Commands\Charge\DeleteLockForSchedulesMaking;
use App\Console\Commands\Charge\DeleteUnlockNotifiedKey;
use App\Console\Commands\Charge\LockForSchedulesMaking;
use App\Console\Commands\Charge\MakeSchedule;
use App\Console\Commands\Charge\ReturnBulkStorageHistoryMakeSchedules;
use App\Console\Commands\Charge\ScheduleDoCharge;
use App\Console\Commands\Charge20_1\BulkOutboundOrderTestCommand;
use App\Console\Commands\Charge20_1\ChangeCommodityPutOnDayTestCommand;
use App\Console\Commands\Charge20_1\CommodityChargeTestCommand;
use App\Console\Commands\Charge20_1\CommodityTypeTestCommand;
use App\Console\Commands\Charge20_1\DailyChargeTestCommand;
use App\Console\Commands\Charge20_1\OutboundOrderTestCommand;
use App\Console\Commands\Charge20_1\WarehouseEntryTestCommand;
use App\Console\Commands\Charge20_2\BulkToCommodityEntryTestCommand;
use App\Console\Commands\Charge20_2\BulkToCommodityTest;
use App\Console\Commands\Charge20_2\BulkWarehouseEntryTestTransport;
use App\Console\Commands\Charge20_2\BulkWarehouseEntryTestTruckTransport;
use App\Console\Commands\Charge20_2\BulkWarehouseEntryTestTruckUnTransport;
use App\Console\Commands\Charge20_2\CommodityToBulkEntryTestCommand;
use App\Console\Commands\Charge20_2\CommodityTypeTestCommand2;
use App\Console\Commands\Charge20_2\CommonCommodityToBulkTest;
use App\Console\Commands\Charge20_2\DailyChargeTestCommand2;
use App\Console\Commands\Charge20_2\PutawayAgain;
use App\Console\Commands\Charge20_2\ReturnPlanEntryTestCommand;
use App\Console\Commands\Charge20_Init\Migrate;
use App\Console\Commands\Charge20_Init\RecoverBulkPutOnAtCommand;
use App\Console\Commands\Charge20_Init\RecoverPutOnAtCommand;
use App\Console\Commands\CopyUserStatementRecord;
use App\Console\Commands\ExportCode;
use App\Console\Commands\Fixtures\AddWIdToBatchOutboundOrders;
use App\Console\Commands\GreySplit\Unite_1;
use App\Console\Commands\GreySplit\Split0;
use App\Console\Commands\GreySplit\Split1;
use App\Console\Commands\GreySplit\Split2_1;
use App\Console\Commands\GreySplit\Split2_2;
use App\Console\Commands\GreySplit\Unite_2;
use App\Console\Commands\GreySplit\Unite_3;
use App\Console\Commands\Manuals\CreateWarehouseEntry;
use App\Console\Commands\Manuals\EmptyBulkCommodityStorage;
use App\Console\Commands\Manuals\EmptyCommodityStorage;
use App\Console\Commands\Manuals\EmptyUserData;
use App\Console\Commands\Manuals\ExportBulkOrder;
use App\Console\Commands\Manuals\ExportCommodityStorage;
use App\Console\Commands\Manuals\FindBulkCommodityLog;
use App\Console\Commands\Manuals\ImportOSMOrder;
use App\Console\Commands\Manuals\InitWarehouse;
use App\Console\Commands\Manuals\MatchBulkOutboundOrderWatermark;
use App\Console\Commands\Manuals\MatchBulkStorageTruckToNormal;
use App\Console\Commands\Manuals\MatchBulkWarehouseStorage;
use App\Console\Commands\Manuals\MatchCommoditySortingCount;
use App\Console\Commands\Manuals\MatchOutboundOrderWarehouseID;
use App\Console\Commands\Manuals\MatchWarehouseEntryWarehouseID;
use App\Console\Commands\Manuals\ScanOutboundOrder;
use App\Console\Commands\Manuals\SendShippingRequest;
use App\Console\Commands\Manuals\SendZFilesRequest;
use App\Console\Commands\SyncAliOrdersInfo;
use App\Console\Commands\SyncAliOrdersLogistics;
use App\Console\Commands\SyncCommodityStockCount;
use App\Console\Commands\SyncOrdersLogisticsStatus;
use App\Console\Commands\SyncOrdersMaBang;
use App\Console\Commands\SyncOrdersWayfair;
use App\Console\Commands\SyncProductsMabang;
use App\Console\Commands\SyncUserState;
use App\Console\Commands\SyncWarehouseHandleItems;
use App\Console\Commands\SystemReconcile;
use App\Console\Commands\TimingTask;
use App\Console\Commands\UpdateWechatOfficalMenu;
use App\Console\Commands\UserPanel\InitUserPanelData;
use App\Console\Commands\ValidateUserStatement;
use App\Helper;
use App\Services\Charge\Schedule\ScheduleServer;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Laravel\Horizon\Lock;

use App\Console\Commands\Fixtures\AddWIdToBatchOutboundOrders;
use App\Console\Commands\CopyUserStatementRecord;
use App\Console\Commands\ExportCode;
use App\Console\Commands\MainSplit\Split1;
use App\Console\Commands\MainSplit\Split2_1;
use App\Console\Commands\MainSplit\Split2_2;
use App\Console\Commands\MainSplit\Splite3;
use App\Console\Commands\MainSplit\Splite4;
use App\Console\Commands\MainSplit\Splite5;
use App\Console\Commands\Manuals\CreateWarehouseEntry;
use App\Console\Commands\Manuals\EmptyBulkCommodityStorage;
use App\Console\Commands\Manuals\EmptyCommodityStorage;
use App\Console\Commands\Manuals\EmptyUserData;
use App\Console\Commands\Manuals\ExportBulkOrder;
use App\Console\Commands\Manuals\ExportCommodityStorage;
use App\Console\Commands\Manuals\FindBulkCommodityLog;
use App\Console\Commands\Manuals\ImportOSMOrder;
use App\Console\Commands\Manuals\InitWarehouse;
use App\Console\Commands\Manuals\MatchBulkOutboundOrderWatermark;
use App\Console\Commands\Manuals\MatchBulkStorageTruckToNormal;
use App\Console\Commands\Manuals\MatchBulkWarehouseStorage;
use App\Console\Commands\Manuals\MatchCommoditySortingCount;
use App\Console\Commands\Manuals\MatchOutboundOrderWarehouseID;
use App\Console\Commands\Manuals\MatchWarehouseEntryWarehouseID;
use App\Console\Commands\Manuals\ScanOutboundOrder;
use App\Console\Commands\Manuals\SendShippingRequest;
use App\Console\Commands\Manuals\SendZFilesRequest;
use App\Console\Commands\MainSplit\Split0;
use App\Console\Commands\SyncAliOrdersInfo;
use App\Console\Commands\SyncAliOrdersLogistics;
use App\Console\Commands\SyncCommodityStockCount;
use App\Console\Commands\SyncOrdersLogisticsStatus;
use App\Console\Commands\SyncOrdersMaBang;
use App\Console\Commands\SyncOrdersWayfair;
use App\Console\Commands\SyncProductsMabang;
use App\Console\Commands\SyncWarehouseHandleItems;
use App\Console\Commands\SyncUserState;
use App\Console\Commands\SystemReconcile;
use App\Console\Commands\TimingTask;
use App\Console\Commands\UpdateWechatOfficalMenu;
use App\Console\Commands\UserPanel\InitUserPanelData;
use App\Console\Commands\ValidateUserStatement;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        // 定时执行
        SyncProductsMabang::class,
        SyncOrdersMaBang::class,
        SyncOrdersWayfair::class,
        SyncOrdersLogisticsStatus::class,
        SyncCommodityStockCount::class,
        SyncWarehouseHandleItems::class,
        SyncUserState::class,
        ValidateUserStatement::class,

        CopyUserStatementRecord::class,
        TimingTask::class,

        InitUserPanelData::class,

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
        BulkStorageBoxItemMakeSchedules::class,
        BulkTransportStorageHistoryMakeSchedules::class,
        ReturnBulkStorageHistoryMakeSchedules::class,
        LockForSchedulesMaking::class,
        CheckSchedulesMakingSituation::class,
        DeleteLockForSchedulesMaking::class,
        DeleteUnlockNotifiedKey::class,
        CompareNoSchedules::class,

        // 手动执行
        EmptyUserData::class,
        CreateWarehouseEntry::class,
        ExportCommodityStorage::class,
        EmptyCommodityStorage::class,
        EmptyBulkCommodityStorage::class,
        ImportOSMOrder::class,
        MatchBulkWarehouseStorage::class,
        MatchBulkStorageTruckToNormal::class,
        MatchCommoditySortingCount::class,
        MatchBulkOutboundOrderWatermark::class,
        MatchOutboundOrderWarehouseID::class,
        MatchWarehouseEntryWarehouseID::class,
        ScanOutboundOrder::class,
        InitWarehouse::class,
        SendShippingRequest::class,
        SendZFilesRequest::class,
        FindBulkCommodityLog::class,
        AddWIdToBatchOutboundOrders::class,

        // 单次执行数据修复
        Commands\Fixtures\InitWarehouseHandleItems::class,
        Commands\Fixtures\InitNextPaidAtCharging::class,
        Commands\Fixtures\RevertTransportBulkWarehouseEntry::class,
        Commands\Export\OutboundOrders::class,
        Commands\Export\CommodityStorageRecords::class,
        Commands\Export\BulkCommodityStorageRecords::class,
        Commands\Fixtures\ProcessImageUrl::class,
        Commands\Fixtures\ProcessBulkStorageRecord::class,
        Commands\Fixtures\ProcessAliOrdersCharge::class,
        Commands\Charge20_Init\InitWarehousesStorage::class,
        Commands\Fixtures\ReplaceOutboundTransportBoxes::class,

        //测试脚本 ，1阶段
        CommodityTypeTestCommand::class,
        CommodityChargeTestCommand::class,
        WarehouseEntryTestCommand::class,
        ReturnPlanEntryTestCommand::class,
        OutboundOrderTestCommand::class,
        BulkOutboundOrderTestCommand::class,
        DailyChargeTestCommand::class,
        ChangeCommodityPutOnDayTestCommand::class,

        //测试脚本 ，2阶段
        CommodityTypeTestCommand2::class,
        BulkWarehouseEntryTestTruckUnTransport::class,
        BulkWarehouseEntryTestTruckTransport::class,
        BulkWarehouseEntryTestTransport::class,
        CommonCommodityToBulkTest::class,
        BulkToCommodityTest::class,
        BulkToCommodityEntryTestCommand::class,
        CommodityToBulkEntryTestCommand::class,
        Commands\Charge20_2\BulkOutboundOrderTestCommand::class,
        Commands\Charge20_2\OutboundOrderTestCommand::class,
        DailyChargeTestCommand2::class,
        PutawayAgain::class,
        Commands\Charge20_2\ChangeCommodityPutOnDayTestCommand::class,

        //仓租 2.0 还原上架时间
        RecoverPutOnAtCommand::class,
        RecoverBulkPutOnAtCommand::class,
        Migrate::class,

        Split0::class,
        Split1::class,
        Split2_1::class,
        Split2_2::class,

        Splite3::class,
        Splite4::class,
        Splite5::class,
        Unite_1::class,
        Unite_2::class,
        Unite_3::class,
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
        $scheduleRunTime2 = Carbon::parse($scheduleRunTime)->addSeconds(60)->format('H:i');
        $scheduleRunTime3 = Carbon::parse($scheduleRunTime)->addSeconds(120)->format('H:i');

        $scheduleLockTime = Carbon::parse($scheduleRunTime)->subSeconds(60)->format('H:i');
        $scheduleLockDuration = 11460; //比三个小时更多一些
        $scheduleCheckStart = Carbon::parse($scheduleRunTime)->addSeconds(240)->format('H:i');
        $scheduleCheckEnd = Carbon::parse($scheduleRunTime)->addSeconds(10800)->format('H:i');
        //info('charge_schedule', [$scheduleRunTime2,$scheduleLockTime,$scheduleCheckStart,$scheduleCheckEnd]);

        //$schedule->command(LockForSchedulesMaking::class, ['--lockSeconds='.$scheduleLockDuration, "--lockType='Small'"])->dailyAt($scheduleLockTime);
        //$schedule->command(LockForSchedulesMaking::class, ['--lockSeconds='.$scheduleLockDuration, "--lockType='Bulk'"])->dailyAt($scheduleLockTime);

        //$schedule->command(CommodityStoragesMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime)->runInBackground();
        //$schedule->command(BulkStorageBoxItemMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime2)->runInBackground();
        //$schedule->command(BulkTransportStorageHistoryMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime3)->runInBackground();
        //$schedule->command(ReturnBulkStorageHistoryMakeSchedules::class, ["--symbol='{$symbol}'"])->dailyAt($scheduleRunTime3)->runInBackground();

        //不断检查计划情况、解锁等。启动的时候应该比扣费计划晚。
        //$schedule->command(CheckSchedulesMakingSituation::class,  ["--symbol='{$symbol}'"])->everyMinute()->between($scheduleCheckStart, $scheduleCheckEnd)->runInBackground();
        //}}}


        $schedule->command('horizon:snapshot')->everyFiveMinutes();
        $schedule->command(SystemReconcile::class)->dailyAt('00:05');

        // 同步阿里订单信息和物流信息
        $schedule->command(SyncAliOrdersInfo::class)->twiceDaily(1, 13)->appendOutputTo(storage_path("logs/cronSyncAliOrdersInfo.log"));
        $schedule->command(SyncAliOrdersLogistics::class)->everyFourHours()->appendOutputTo(storage_path("logs/cronSyncAliOrdersLogistics.log"));

        // 同步客户状态
        $schedule->command(SyncUserState::class)->everyFourHours()->appendOutputTo(storage_path("logs/cron-sync-user-state.log"));

        # 清理 telescope 产生的数据
        $schedule->command('telescope:prune')->daily();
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
