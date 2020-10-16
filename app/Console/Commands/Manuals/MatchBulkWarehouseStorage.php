<?php

namespace App\Console\Commands\Manuals;

use App\BulkWarehouseEntry;
use Illuminate\Console\Command;
use App\CommodityWarehouse;
use App\OutboundOrder;

class MatchBulkWarehouseStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'match:bulk-warehouse-storage {--entryid=0} {--arrivedcount=0} {--truck=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复大宗头程包含的货物与其占用的储位中放置的货物数量一致';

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
        $entry = BulkWarehouseEntry::where('entryId', $this->option('entryid'))->first();
        $isTruck = $this->option('entryid') == 1;
        $arrivedCount = $this->option('arrivedcount') == 0 ? $entry->boxes->count() : $this->option('arrivedcount');

        if (!$entry) return;

        $boxes = $entry->splitApartItemsToBoxes($arrivedCount, $isTruck);
        $this->line(json_encode($boxes));
    }
}
