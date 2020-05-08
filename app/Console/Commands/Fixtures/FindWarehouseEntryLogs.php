<?php

namespace App\Console\Commands\Fixtures;

use App\Commodity;
use App\BulkCommodity;
use App\WarehouseEntry;
use App\BulkWarehouseEntry;
use Illuminate\Console\Command;
use Carbon\Carbon;

class FindWarehouseEntryLogs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fix:warehouse-entry-logs {--bulk=0} {--warehouseid=0} {--userid=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '查找头程上架入库记录';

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
        if ($this->option('userid') == 0) {
            $this->line("UserID required.");
            return;
        }

        if ($this->option('warehouseid') == 0) {
            $this->line("WarehouseID required.");
            return;
        }

        $query = $this->option('bulk') == '0' ? WarehouseEntry::query() : BulkWarehouseEntry::query();
        $entries = $query->where('warehouse_id', $this->option('warehouseid'))->where('user_id', $this->option('userid'))->get();

        foreach ($entries as $entry) {
            foreach ($entry->items as $item) {
                $commodity = $item->commodity;
                $this->line($entry->entryId . "," . $item->box->boxId . "," . $commodity->declareChineseName . "," . $commodity->barCode . "," . $item->count . "," . $item->updated_at);
            }
        }
    }
}
