<?php

namespace App\Console\Commands\Manuals\Caches;

use App\BulkOutboundOrder;
use App\Helper;
use Illuminate\Console\Command;

/**
 * @deprecated
 */
class RefreshBulkOutboundOrderCaches extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:caches:refresh-bulk-outbound-order-caches  {--offset=0} {--limit=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '重新生成bulk-outbound-orders的dataCaches缓存等。';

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
        \App\Helper::deprecatedLog('RefreshBulkOutboundOrderCaches');
        $offset = $this->option('offset');
        $limit = $this->option('limit');

        if (!Helper::isIntNum($offset) || $offset < 0 || !Helper::isIntNum($limit) || $limit <= 0) {
            throw new \Exception('wrong parameters for offset or limit.');
        }
        if ($limit > 1000) {
            throw new \Exception('limit number is too big.');
        }

        $ids = BulkOutboundOrder::query()
            ->select('id')
            ->offset($offset)
            ->limit($limit)
            ->orderBy('created_at', 'desc')
            ->pluck('id');
        foreach ($ids as $_id) {
            $order = BulkOutboundOrder::find($_id);
            try {
                if (empty($order)) {
                    continue;
                }
                $order->makeCachedTrackings(false, true);
                $order->makeCachedCommodities(true);
            } catch (\Exception $e) {
                $this->comment('ERROR:' . $e->getMessage());
                Helper::writeLog('cache_debug', 'BulkOutboundOrder refresh ERROR:' . $_id . '|' . $e->getMessage());
            }
        }
    }
}
