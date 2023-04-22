<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\BatchOutboundOrder;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Console\Command;

class AddWIdToBatchOutboundOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:fixtures:add-warehouse-id-to-batch-outbound-orders  {--offset=0} {--limit=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'AddWarehouseIdToBatchOutboundOrders。';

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

        $bs = BatchOutboundOrder::withTrashed()
            ->select('id')
            ->offset($offset)
            ->limit($limit)
            ->orderBy('created_at', 'desc')
            ->get();
        foreach ($bs as $b) {
            try {
                if (empty($b)) {
                    continue;
                }
                //if($b->warehouse_id > 0) continue;
                $oList = OutboundOrder::query()->select('warehouse_id')
                    ->where('batch_id', $b->id)->get();
                foreach ($oList as $o) {
                    if (empty($o) || empty($o->warehouse_id)) {
                        continue;
                    }
                    $b->warehouse_id = $o->warehouse_id;
                    $b->save();
                    break;
                }
            } catch (\Exception $e) {
                //throw new $e;
                $this->comment('ERROR:' . $e->getMessage());
                Helper::writeLog('batch_add_wid_debug', 'BatchOutboundOrder add ware id ERROR:' . $b->id . '|' . $e->getMessage());
            }
        }
    }
}
