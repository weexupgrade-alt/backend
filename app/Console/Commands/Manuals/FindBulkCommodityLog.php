<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use Illuminate\Console\Command;
use App\ModelLog;

/**
 * note: 这个文件应该废弃了
 */
class FindBulkCommodityLog extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:find:bulk-commodity-log {--commodityid=0} {--warehouseid=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '查询大宗产品出入库记录';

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
        $commodityId = $this->option('commodityid');
        $warehouseId = $this->option('warehouseid');

        if ($commodityId == 0) {
            return;
        }
        if ($warehouseId == 0) {
            $warehouseId = 1;
        }

        $logs = ModelLog::where('warehouse_id', $warehouseId)->where('logable_type', BulkCommodity::class)->whereRaw("meta::json->>'commodity_id'=?", $commodityId)->get();
        foreach ($logs as $log) {
            $event = $log->event;
            $meta = '';
            foreach ($log->meta as $key => $value) {
                $meta .= ', ' . $value . '(' . $key . ')';
            }
            $this->line($log->warehouse_id . ', ' . $event . $meta . ', ' . $log->created_at);
        }
    }
}
