<?php

namespace App\Console\Commands\Ones\Fixtures;

use Illuminate\Console\Command;

class RevertTransportBulkWarehouseEntry extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:revert-transport-bulk-warehouse-entry';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '回滚已上架的转运大宗头程（非卡车批次）';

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
        $storageIds = [10279, 10280];
        foreach ($storageIds as $storageId) {
            $storage = \App\BulkWarehouseStorage::find($storageId);
            foreach ($storage->storageBoxes as $box) {
                $this->line('Empty storage box items...');
                $box->items()->delete();
                $box->boxMap()->delete();
                $this->line('Empty storage box...');
                $box->delete();
            }
            foreach ($storage->histories as $history) {
                $this->line('Empty storage history...');
                $history->delete();
            }
            $this->line('Empty storage...');
            $storage->user_id = null;
            $storage->source = null;
            $storage->save();
        }
        $entry = \App\BulkWarehouseEntry::find(2797);
        foreach ($entry->boxes as $box) {
            $this->line('Revert entry box state...');
            $box->state = \App\BulkWarehouseEntryBox::STATE_WAIT;
            $box->save();

            foreach ($box->items as $item) {
                $this->line('Revert entry box item mounted count...');
                $item->mounted_count = 0;
                $item->save();
            }
        }
        $this->line('Revert entry state...');
        $entry->state = \App\BulkWarehouseEntry::STATE_SHIPPING;
        $entry->is_transport = false;
        $entry->state_table = null;
        $entry->save();

        $this->line('Revert commodity warehouse storage count...');
        $commodityIds = [
            [214077, 0,], // CommodityWarehouse ID, Storage count
            [214383, 0,],
            [214023, 0,],
            [214428, 0,],
            [214032, 0,],
            [214473, 0,],
            [214374, 0,],
            [214347, 0,],
            [214050, 0,],
            [215166, 0,],
            [214041, 0,],
            [214365, 0,],
            [214356, 0,],
            [214446, 0,],
            [213996, 0,],
            [214068, 0,],
            [214491, 0,],
            [214059, 0,],
            [214419, 0,],
            [214482, 0,],
            [213987, 0,],
            [214491, 13,],
            [214014, 0,],
            [214392, 0,],
            [214077, 18,],
        ];
        foreach ($commodityIds as $cwId) {
            $i = \App\BulkCommodityWarehouse::find($cwId[0]);
            $i->total_mounted_count -= $cwId[1];
            $i->save();
        }
    }
}
