<?php

namespace App\Console\Commands\Ones\Release\InboundOrder;

use App\InboundOrder;
use App\InboundOrderBox;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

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

        $query = InboundOrder::query()
            ->where('state', InboundOrder::STATE_ON_SHELVES);
        $count = $query->count();
        $bar = $this->output->createProgressBar($count);
        $bar->start();

        $query->chunkById(1500, function ($items) use (&$bar, $save) {
            /** @var InboundOrder $item */
            foreach ($items as $item) {
                // 循环保存箱子状态
                /** @psalm-suppress UndefinedMagicMethod */
                $item->boxes
                    ->where('state', '!=', InboundOrderBox::STATE_DISABLED)
                    ->each(function ($box) use ($save) {
                        if ($save) {
                            $box->state = InboundOrderBox::STATE_CHECKED;
                            // 如果数据有变动，则进行保存
                            if ($box->isDirty()) {
                                $box->save();
                            }
                        }
                    });
                $bar->advance();
            }
        });
    }
}
// @codingStandardsIgnoreEnd
