<?php

namespace App\Console\Commands\Manuals\Caches;

use App\Helper;
use App\OutboundOrderPickingBatch;
use Illuminate\Console\Command;

class RefreshBatchOrderCaches extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:caches:refresh-batch-order-caches  {--offset=0} {--limit=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '重新生成batch-outbound-orders的dataCaches缓存等。';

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
        $offset = $this->option('offset');
        $limit = $this->option('limit');

        if (!Helper::isIntNum($offset) || $offset < 0 || !Helper::isIntNum($limit) || $limit <= 0) {
            throw new \Exception('wrong parameters for offset or limit.');
        }
        if ($limit > 1000) {
            throw new \Exception('limit number is too big.');
        }

        $c = OutboundOrderPickingBatch::query()
            ->select('id')
            ->offset($offset)
            ->limit($limit)
            ->orderBy('created_at', 'desc')
            ->get();
        foreach ($c as $b) {
            try {
                $_id = is_object($b) ? $b->id : null;
                $b->makeCachedOrderItemsCount(false, true);
            } catch (\Exception $e) {
                $this->comment('ERROR:' . $e->getMessage());
                Helper::writeLog('cache_debug', 'BatchOutboundOrder refresh ERROR:' . $_id . '|' . $e->getMessage());
            }
        }
    }
}
