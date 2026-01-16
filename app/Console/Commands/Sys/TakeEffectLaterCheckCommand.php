<?php

namespace App\Console\Commands\Sys;

use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class TakeEffectLaterCheckCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:take-effect-later-check';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '延迟生效时间检查脚本';

    // 延迟生效计划配置数组
    private $takeEffectLaterSchedules = [
        //[
        //    "name" => "新版处理费",
        //    "date" => "2026-02-01",
        //    "status" => "unconfirmed" // 与业务确认最终生效后，手动改为 confirmed ，则不再发送提醒
        //]
        // 可以添加更多计划，例如：
        // [
        //     "name" => "仓储费",
        //     "date" => "2026-03-15",
        //     "status" => "unconfirmed"
        // ]
    ];

    // 提前提醒的天数（可配置）
    private $daysBeforeReminder = 10;

    private $notificationSent = false;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $currentTime = Carbon::now();

        foreach ($this->takeEffectLaterSchedules as $schedule) {
            try {
                $effectiveDate = Carbon::parse($schedule['date']);
                $daysUntilEffective = $currentTime->diffInDays($effectiveDate, false);
                if (
                    $daysUntilEffective > 0 &&
                    $daysUntilEffective <= $this->daysBeforeReminder &&
                    $schedule['status'] === 'unconfirmed'
                ) {

                    $this->sendNotification($schedule, $daysUntilEffective);
                }
            } catch (\Exception $e) {
                $this->error("处理计划 '{$schedule['name']}' 时出错: " . $e->getMessage());
                continue;
            }
        }

        if ($this->notificationSent) {
            $this->info('已发送飞书通知');
        } else {
            $this->info('无需要发送的通知');
        }

        return 0;
    }

    /**
     * 发送飞书通知，并打印日志
     *
     * @param array $schedule
     * @param int $daysUntilEffective
     * @return void
     */
    public function sendNotification(array $schedule, int $daysUntilEffective)
    {
        // 构造更详细的通知信息
        $info = "【延迟生效时间检查】\n" .
            "📅 项目名称：{$schedule['name']}\n" .
            "⏰ 生效日期：{$schedule['date']}\n" .
            "⏳ 剩余天数：{$daysUntilEffective} 天\n" .
            "🚨 状态：未确认 (Unconfirmed)\n" .
            "📝 说明：该计划需要进行最终确认，请及时处理。";
        $this->notificationSent = true;
        // 发送飞书通知
        Feishu::sendNotifyText(nl2br($info), 'critical');
    }
}
