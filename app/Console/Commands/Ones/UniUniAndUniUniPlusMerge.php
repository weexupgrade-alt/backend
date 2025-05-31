<?php

namespace App\Console\Commands\Ones;

use App\OutboundOrder;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class UniUniAndUniUniPlusMerge extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:uniuni-and-uniuni-plus-merge {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '';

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
     * @return int
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (!$this->confirmToProceed()) {
            return 0;
        }
        $save = (int)$this->option('save');
        $query = OutboundOrder::query()
            ->where('shipping_channel_key', 'UNIUNI_PLUS')
            ->orderBy('id')->withTrashed();

        $this->line('开始合并UNIUNI_PLUS渠道订单数据');
        $total = $query->count();
        $bar = $this->output->createProgressBar($total);

        $bar->start();
        $query->chunkById(1000, function ($outboundOrders) use ($bar, $save) {
            $outboundOrders->each(function ($outboundOrder) use ($bar, $save) {
                if (1 == $save) {
                    $outboundOrder->shipping_channel_key = 'UNIUNI';
                    if ($outboundOrder->state == OutboundOrder::STATE_FINISHED) {
                        $chargedMetaAttributes = $outboundOrder->charged_meta;
                        if (isset($chargedMetaAttributes['attributes'])) {
                            $chargedMetaA = $chargedMetaAttributes['attributes'];
                            $chargedMetaAttributes['attributes'] = array_merge($chargedMetaA, [
                                'key' => 'UNIUNI',
                                'name' => 'UNIUNI',
                                'chinese_name' => 'UNIUNI',
                                'english_name' => 'UNIUNI',
                            ]);
                            $outboundOrder->charged_meta = $chargedMetaAttributes;
                        }
                    }
                    $outboundOrder->save();
                }
                $bar->advance();
            });
        });
        $bar->finish();
        $this->line("");
        $this->line('合并UNIUNI_PLUS渠道订单完成');
        return 0;
    }
}
