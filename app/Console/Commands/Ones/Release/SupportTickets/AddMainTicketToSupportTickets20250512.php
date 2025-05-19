<?php

namespace App\Console\Commands\Ones\Release\SupportTickets;

use App\Helper;
use App\SupportTicket;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class AddMainTicketToSupportTickets20250512 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:release:supportTickets:add-main_ticket-to-supportTickets-20250512 {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给「工单列表」增加默认的 main_ticket';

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
     * @return void
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->handelMsg('保存数据');
        } else {
            $this->handelMsg('不保存数据');
        }

        // 按 ticket_id 分组，查询工单总数
        $totalTickets = SupportTicket::query()
            ->distinct('ticket_id')
            ->count('ticket_id');

        $this->handelMsg('总共有 ' . $totalTickets . ' 条记录');

        // 初始化进度条
        $this->output->progressStart($totalTickets);

        // 按 ticket_id 分组，查询每个 ticket_id 的工单
        SupportTicket::query()
            ->select('ticket_id')
            ->distinct('ticket_id')      // 明确指定 DISTINCT 字段
            ->orderBy('ticket_id', 'asc') // 必须与 DISTINCT 字段一致
            ->chunk(500, function ($tickets) use ($save) {
                foreach ($tickets as $ticket) {
                    // 找到 ticket_id 对应的工单，按时间升序排序取第一个为主工单
                    $mainTicket = SupportTicket::query()
                        ->where('ticket_id', $ticket->ticket_id)
                        ->orderBy('created_at', 'asc')
                        ->first();
                    // 更新 main_ticket 字段
                    $mainTicket->main_ticket = true;
                    $this->handelMsg('更新工单：' . $mainTicket->ticket_id . '的 main_ticket 为 true');
                    if (1 == $save) {
                        $mainTicket->save();
                    }

                    // 更新进度
                    $this->output->progressAdvance();
                }
            });

        // 完成进度条
        $this->output->progressFinish();
        $this->handelMsg('处理完成');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('add-main_ticket-to-supportTickets-20250512', $msg);
    }
}
