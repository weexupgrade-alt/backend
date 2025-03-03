<?php

namespace App\Console\Commands\Ones\Release\InboundOrder;

use App\Helper;
use App\InboundOrder;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class AddLoadTypeToInboundOrder20250214 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:release:inboundOrder:add-loadType-to-inboundOrder-20250214 {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给「整柜类型的入库单」增加默认的 load_type floor';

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

        // 获取总的记录数量
        $totalOrders = InboundOrder::query()
            ->where('entry_type', InboundOrder::TYPE_FULL)
            ->whereNull('load_type')
            ->count();

        $this->handelMsg('总共有 ' . $totalOrders . ' 条记录');

        // 初始化进度条
        $this->output->progressStart($totalOrders);

        InboundOrder::query()
            ->where('entry_type', InboundOrder::TYPE_FULL)
            ->whereNull('load_type')
            ->chunkById(500, function ($inboundOrders) use ($save) {
                foreach ($inboundOrders as $inboundOrder) {
                    $inboundOrder->load_type = InboundOrder::LOAD_TYPE_FLOOR;
                    $this->handelMsg('更新入库单：' . $inboundOrder->entryId . ' 的 load_type 为 floor');
                    if (1 == $save) {
                        $inboundOrder->save();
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

        Helper::WriteLog('add-loadType-to-inboundOrder-20250214', $msg);
    }
}
