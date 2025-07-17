<?php

namespace App\Console\Commands\Ones\Release\InboundOrder;

use App\InboundOrder;
use App\InboundOrderBox;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class HandleInboundBoxState extends Command
{
    use ConfirmableTrait;

    protected $signature = 'one:release:inbound-box-state {--save=0}';

    protected $description = '处理头程箱子状态，如果是已上架头程将箱子状态改为已上架';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (!$this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->info('保存数据');
        } else {
            $this->info('不保存数据');
        }

        if ($save) {
            DB::table('inbound_order_boxes as b')
                ->join('inbound_orders as o', 'b.entry_id', '=', 'o.id')
                ->where('o.state', InboundOrder::STATE_ON_SHELVES)
                ->where('b.state', '!=', InboundOrderBox::STATE_DISABLED)
                ->update(['b.state' => InboundOrderBox::STATE_CHECKED]);

            $this->info('批量更新完成！');
        } else {
            $count = DB::table('inbound_orders')
                ->where('state', InboundOrder::STATE_ON_SHELVES)
                ->count();
            $this->info("可更新箱子数：{$count}");
        }

//        $query = InboundOrder::query()
//            ->where('state', InboundOrder::STATE_ON_SHELVES);
//        $count = $query->count();
//        $bar = $this->output->createProgressBar($count);
//        $bar->start();
//
//        foreach (InboundOrder::query()->where('state', InboundOrder::STATE_ON_SHELVES)->cursor() as $order) {
//            $boxes = $order->boxes()
//                ->where('state', '!=', InboundOrderBox::STATE_DISABLED)
//                ->get();
//
//            foreach ($boxes as $box) {
//                if ($save) {
//                    $box->state = InboundOrderBox::STATE_CHECKED;
//                    // 如果数据有变动，则进行保存
//                    if ($box->isDirty()) {
//                        $box->save();
//                    }
//                }
//            }
//
//            $bar->advance();
//        }




//        $query->chunkById(1500, function ($items) use (&$bar, $save) {
//            /** @var InboundOrder $item */
//            foreach ($items as $item) {
//                // 循环保存箱子状态
//                /** @psalm-suppress UndefinedMagicMethod */
//                $item->boxes
//                    ->where('state', '!=', InboundOrderBox::STATE_DISABLED)
//                    ->each(function ($box) use ($save) {
//                        if ($save) {
//                            $box->state = InboundOrderBox::STATE_CHECKED;
//                            // 如果数据有变动，则进行保存
//                            if ($box->isDirty()) {
//                                $box->save();
//                            }
//                        }
//                    });
//                $bar->advance();
//            }
//        });
    }
}
// @codingStandardsIgnoreEnd
