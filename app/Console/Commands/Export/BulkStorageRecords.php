<?php

namespace App\Console\Commands\Export;

use App\InventoryLog;
use App\Services\ExcelWriter\OutboundOrderWriter;
use App\OrderAddress;
use App\OutboundOrder;
use League\Csv\Writer;
use Illuminate\Console\Command;

class BulkStorageRecords extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'export:bulk-storage-records
                            {--skip=0} {--limit=0} {--step=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出大宗出入库记录';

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
        $logs = \App\ModelLog::where('event', InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE)
            ->where('warehouse_id', 2)
            ->orderBy('id', 'desc')
            ->skip(1000 * $this->option('p'))
            ->take(1000)
            ->get();
        $isChinese = true;

        $collect = $logs->transform(function ($log) use ($isChinese) {
            $commodity = \App\BulkCommodity::withTrashed()->find($log->meta['commodity_id']);

            if (isset($commodity)) {
                $log['user_id'] = $commodity->user_id;
                $log['name'] = $commodity->declareName;
                $log['bar_code'] = $commodity->barCode;

                if (isset($log->meta['entry_id'])) {
                    $log['type'] = $isChinese ? '头程入库' : 'Inbound Shipment Increase';
                    $log['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                } elseif (isset($log->meta['order_id'])) {
                    $order = \App\BulkOutboundOrder::where('orderId', $log->meta['order_id'])->first();
                    $log['type'] = empty($order) ? "" : $order->type;
                    $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif (isset($log->meta['change-type']) && $log->meta['change-type'] == 'discard') {
                    $log['type'] = $isChinese ? '弃置' : 'Dispose';
                    $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif ($log->meta['before_count'] > $log->meta['after_count']) {
                    $log['type'] = $isChinese ? '大转小' : 'Bulk to Dropshipping';
                    $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } else {
                    $log['type'] = $isChinese ? '退仓入库' : 'Transfer Shipment Increase';
                    $log['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                }

                if (isset($log->meta['change-type']) && $log->meta['change-type'] == 'delete-plan') {
                    $log['type'] = $isChinese ? '储位清空' : 'Storage Unit Clear';
                    $log['count'] = $log->meta['count'];
                }
            }

            return $log;
        });

        $logs = $collect->filter(function ($log) {
            return $log['user_id'] == 81909;
        });

        foreach ($logs as $log) {
            $this->line($log->id . ',' . $log->user_id . ',' . $log->name . ',' . $log->bar_code . ',' . $log->type . ',' . $log->count . ',' . $log->created_at);
        }
    }
}
