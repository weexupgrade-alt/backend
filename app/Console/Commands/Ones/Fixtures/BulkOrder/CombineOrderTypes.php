<?php

namespace App\Console\Commands\Ones\Fixtures\BulkOrder;

use App\BulkOutboundOrder;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class CombineOrderTypes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:fixtures:bulk-order:combine-order-types {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '合并大宗订单的类型';

    public const LOG = 'combine_order_types';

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
        $toSave = 1 == $this->option('save') ? true : false;
        $this->comment('START bulkOrder:CombineOrderTypes.' . (int)$toSave);
        $savedCount = 0;
        $cantTransferCount = 0;

        BulkOutboundOrder::withTrashed()->chunk(1000, function ($orders) use ($toSave, &$savedCount, &$cantTransferCount) {
            foreach ($orders as $_order) {
                if (!($_order->source)) {
                    Helper::writeLog(static::LOG, 'source is empty.' . $_order->id);
                    continue;
                }
                $cantTransferTypes = ['ve'];
                if (in_array($_order->type, BulkOutboundOrder::supportOrderTypes())) {
                    continue;
                } elseif (in_array($_order->source, $cantTransferTypes)) {
                    $cantTransferCount++;
                    $newType = $_order->source;
                    $transMsg = 'transfer type : old=' . $_order->type . '| new=' . $newType . '| id=' . $_order->id;
                } else {
                    $newType = BulkOutboundOrder::sourceToType($_order->source);
                    $transMsg = 'transfer type : old=' . $_order->type . '| new=' . $newType . '| id=' . $_order->id;
                }

                $this->line($transMsg);
                if ($toSave) {
                    Helper::writeLog(static::LOG, $transMsg);
                    BulkOutboundOrder::flushEventListeners(); // 防止booting事件等.（也会让audtis不记录）
                    $_order->type = $newType;
                    $_order->save();
                    $savedCount++;
                }
            }
        });

        $this->comment('DONE savedCount=' . $savedCount . ' | cantTransferCount=' . $cantTransferCount);
    }
}
